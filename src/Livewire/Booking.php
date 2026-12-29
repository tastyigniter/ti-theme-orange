<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire;

use Carbon\Carbon;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Support\Facades\File;
use Igniter\Local\Facades\Location;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Actions\EnsureUniqueProcess;
use Igniter\Orange\Livewire\Concerns\UsesCaptcha;
use Igniter\Orange\Livewire\Forms\BookingForm;
use Igniter\Reservation\Classes\BookingManager;
use Igniter\Reservation\Classes\TableSelection;
use Igniter\Reservation\Exceptions\TableNotAvailableException;
use Igniter\Reservation\Models\Concerns\LocationAction;
use Igniter\System\Facades\Assets;
use Igniter\User\Facades\Auth;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use stdClass;
use Throwable;

/**
 * Booking component
 *
 * @property-read Collection $timeslots
 * @property-read array $floorPlan
 * @property-read array|null $selectedTable
 */
final class Booking extends Component
{
    use ConfigurableComponent;
    use UsesCaptcha;
    use UsesPage;

    public const string STEP_PICKER = 'picker';

    public const string STEP_TIMESLOT = 'timeslot';

    public const string STEP_TABLE = 'table';

    public const string STEP_BOOKING = 'booking';

    public BookingForm $form;

    /** Enable to display a calendar view for date selection */
    #[Locked]
    public bool $useCalendarView = true;

    /** Whether the telephone field should be required */
    #[Locked]
    public bool $telephoneIsRequired = true;

    /** Whether to hide the time picker */
    #[Locked]
    public bool $hideTimePicker = false;

    /** Day of the week start the calendar. 0 (Sunday) to 6 (Saturday). */
    #[Locked]
    public int $weekStartOn = 0;

    /** The minimum guest size */
    #[Locked]
    public int $minGuestSize = 2;

    /** The maximum guest size */
    #[Locked]
    public int $maxGuestSize = 20;

    #[Locked]
    public int $noOfSlots = 6;

    /** Page to redirect to when checkout is successful */
    #[Locked]
    public string $successPage = 'reservation.success';

    #[Locked]
    public ?string $calendarLocale = null;

    #[Url(as: 'step')]
    public string $pickerStep = 'start';

    #[Url(history: true)]
    public ?string $date = null;

    #[Url(history: true)]
    public ?int $guest = null;

    #[Url(history: true)]
    public ?string $time = null;

    #[Locked]
    public $startDate;

    #[Locked]
    public $endDate;

    #[Locked]
    public array $dates = [];

    #[Locked]
    public array $disabledDates = [];

    /** Table the customer chose on the floor plan, held for them until they confirm */
    #[Locked]
    public ?int $tableId = null;

    /**
     * @var BookingManager
     */
    protected $manager;

    public static function componentMeta(): array
    {
        return [
            'code' => 'igniter-orange::booking',
            'name' => 'igniter.orange::default.component_booking_title',
            'description' => 'igniter.orange::default.component_booking_desc',
        ];
    }

    public function defineProperties(): array
    {
        return [
            'useCalendarView' => [
                'label' => 'Use the calendar view for date selection.',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'hideTimePicker' => [
                'label' => 'Hide the time picker.',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'weekStartOn' => [
                'label' => 'Day of the week to start on. 0 (Sunday) to 6 (Saturday).',
                'type' => 'number',
                'validationRule' => 'required|integer|between:0,6',
            ],
            'minGuestSize' => [
                'label' => 'Minimum number of guests allowed for a reservation',
                'type' => 'number',
                'validationRule' => 'required|integer',
            ],
            'maxGuestSize' => [
                'label' => 'Maximum number of guests allowed for a reservation.',
                'type' => 'number',
                'validationRule' => 'required|integer',
            ],
            'noOfSlots' => [
                'label' => 'Number of time slots to display in the reduced timeslots view',
                'type' => 'number',
                'validationRule' => 'required|integer',
            ],
            'telephoneIsRequired' => [
                'label' => 'Require telephone number for booking.',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'successPage' => [
                'label' => 'Page to redirect to when the booking is successful',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
        ] + $this->captchaProperties();
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.booking', [
            'customer' => Auth::customer(),
            'locationCurrent' => Location::current(),
        ]);
    }

    public function mount(): void
    {
        Assets::addCss('$/igniter/css/vendor.css', 'vendor-css');

        $this->calendarLocale = strtolower(str_before(str_before(app()->getLocale(), '_'), '-'));
        if ($this->calendarLocale !== 'en' && File::symbolizePath($localPath = '$/igniter-orange/js/locales/flatpickr/'.$this->calendarLocale.'.js')) {
            Assets::addJs($localPath, 'flatpickr-locale-js');
        }

        Assets::addCss('igniter.admin::css/formwidgets/datepicker.css', 'datepicker-css');
        Assets::addJs('igniter-orange::/js/booking.js', 'booking-js');
        Assets::addCss('igniter-orange::/css/booking.css', 'booking-css');

        $this->prepareDates();
        $this->prepareProps();

        // A bookmarked or shared ?step=table link must not show the picker once the location turns it off
        if ($this->pickerStep === self::STEP_TABLE && !$this->tableSelectionEnabled()) {
            $this->pickerStep = self::STEP_TIMESLOT;
        }
    }

    public function boot(): void
    {
        $this->manager = resolve(BookingManager::class);
        $this->manager->useLocation(Location::current());
    }

    public function updating($name, $value): void
    {
        if ($name === 'date') {
            unset($this->timeslots);
        }
    }

    public function onSave(): void
    {
        $this->pickerStep = self::STEP_PICKER;

        [$minGuestSize, $maxGuestSize] = $this->guestSizeLimits();

        $this->validate([
            'guest' => ['required', 'integer', 'min:'.$minGuestSize, 'max:'.$maxGuestSize],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
        ], [], [
            'guest' => lang('igniter.reservation::default.label_guest_num'),
            'date' => lang('igniter.reservation::default.label_date'),
            'time' => lang('igniter.reservation::default.label_time'),
        ]);

        if ($errors = $this->bookingDateTimeErrors()) {
            throw ValidationException::withMessages($errors);
        }

        $this->pickerStep = self::STEP_TIMESLOT;
    }

    public function onSelectTime(string $time): void
    {
        $this->time = $time;

        $this->onSave();

        if ($this->pickerStep === self::STEP_TIMESLOT) {
            $this->releaseTable();
            $this->pickerStep = $this->tableSelectionEnabled() ? self::STEP_TABLE : self::STEP_BOOKING;
        }
    }

    public function onSelectTable(int $tableId): void
    {
        if (!$this->tableSelectionEnabled() || !$this->date || !$this->time) {
            return;
        }

        $this->resetErrorBag('tableId');

        try {
            $this->manager->tableSelection()->hold($tableId, $this->selectedDateTime(), (int)$this->guest, $this->tableHoldToken());
            $this->tableId = $tableId;
            $this->pickerStep = self::STEP_BOOKING;
        } catch (TableNotAvailableException $ex) {
            $this->tableId = null;
            $this->addError('tableId', $ex->getMessage());
        }

        unset($this->floorPlan);
    }

    public function onSkipTable(): void
    {
        $this->resetErrorBag('tableId');
        $this->releaseTable();
        $this->pickerStep = self::STEP_BOOKING;
    }

    public function onChangeTable(): void
    {
        if ($this->tableSelectionEnabled()) {
            $this->pickerStep = self::STEP_TABLE;
            unset($this->floorPlan);
        }
    }

    public function onComplete()
    {
        $customer = Auth::customer();

        try {
            $this->form->withValidator(function($validator): void {
                $validator->after(function($validator): void {
                    // Limits are worked out again from the location, never taken from the browser
                    [$minGuestSize, $maxGuestSize] = $this->guestSizeLimits();
                    if (!$this->guest || $this->guest < $minGuestSize || $this->guest > $maxGuestSize) {
                        $validator->errors()->add('guest', sprintf('Number of guests must be between %s and %s',
                            $minGuestSize, $maxGuestSize,
                        ));
                    }

                    if (!$this->selectedDate() instanceof Carbon) {
                        $validator->errors()->add('date', __('validation.date_format', [
                            'attribute' => lang('igniter.reservation::default.label_date'), 'format' => 'Y-m-d',
                        ]));
                    }

                    if ($this->time && !preg_match('/^\d{2}:\d{2}$/', $this->time)) {
                        $validator->errors()->add('time', 'Time must be in HH:MM format.');
                    } elseif (!$this->time) {
                        $validator->errors()->add('time', __('validation.required', [
                            'attribute' => lang('igniter.reservation::default.label_time'),
                        ]));
                    }

                    if ($this->telephoneIsRequired && blank($this->form->telephone ?? Auth::customer()?->telephone)) {
                        $validator->errors()->add('telephone', __('validation.required', [
                            'attribute' => lang('igniter.reservation::default.label_telephone'),
                        ]));
                    }

                    foreach ($this->bookingDateTimeErrors() as $field => $message) {
                        if (!$validator->errors()->has($field)) {
                            $validator->errors()->add($field, $message);
                        }
                    }
                });
            });

            $this->form->validate();
            $this->validateCaptcha();

            $reservation = $this->manager->loadReservation();

            $data = [
                'sdateTime' => make_carbon($this->date.' '.$this->time)->format('Y-m-d H:i'),
                'guest' => $this->guest,
                'first_name' => $this->form->firstName,
                'last_name' => $this->form->lastName,
                'email' => $customer ? $customer->email : $this->form->email,
                'telephone' => $this->form->telephone ?? $customer->telephone ?? '',
                'comment' => $this->form->comment,
                'dining_table_id' => $this->tableSelectionEnabled() ? $this->tableId : null,
                'table_hold_token' => $this->tableHoldToken(),
            ];

            $lockKey = 'booking-reservation-lock-'.md5(Location::current()?->getKey().$this->date.$this->time);
            resolve(EnsureUniqueProcess::class)->attemptWithLock($lockKey, function() use ($reservation, $data): void {
                $this->manager->saveReservation($reservation, $data);
            });

            $this->reset();

            return $this->redirect(page_url($this->successPage, [
                'hash' => $reservation->hash,
                'location' => Location::current()->permalink_slug,
            ]));
        } catch (TableNotAvailableException $ex) {
            // The chosen table was taken (or nothing is free): send the customer back to choose again
            $this->tableId = null;
            $this->pickerStep = $this->tableSelectionEnabled() ? self::STEP_TABLE : self::STEP_TIMESLOT;
            $this->addError($this->pickerStep === self::STEP_TABLE ? 'tableId' : 'time', $ex->getMessage());
            unset($this->floorPlan, $this->timeslots, $this->reducedTimeslots);

            $this->dispatch('booking::alert', show: false);
        } catch (ApplicationException $ex) {
            $this->dispatch(
                'booking::alert',
                show: true,
                message: lang('igniter.orange::default.alert_reservation_process_failed'),
                exception: $ex->getMessage(),
            );
        } catch (Throwable $ex) {
            $this->dispatch('booking::alert', show: false);

            throw $ex;
        }

        return null;
    }

    #[Computed]
    public function timeslots(): Collection
    {
        return $this->manager->makeTimeSlots(make_carbon($this->date))
            ->map(fn($dateTime): Carbon => make_carbon($dateTime));
    }

    #[Computed]
    public function reducedTimeslots()
    {
        $timeslots = $this->timeslots->values();
        $selectedDate = make_carbon($this->date);
        $selectedDateTime = make_carbon($this->date.' '.$this->time);
        $numberOfSlots = $this->noOfSlots ?: $timeslots->count();
        /** @var LocationAction $location */
        $location = Location::current();
        $checkAvailability = $location->shouldAutoAllocateTable() || $location->shouldAllowTableSelection();

        // Find the index of the currently selected time slot
        $selectedIndex = $timeslots->search(fn(Carbon $slot): bool => $slot->isSameAs('Y-m-d H:i', $selectedDateTime));

        // Calculate the starting index for the slice, centered around the selected slot
        $startIndex = max(0, $selectedIndex - (int)($numberOfSlots / 2) - 1);

        $reducedTimeslots = $timeslots->slice($startIndex, $numberOfSlots);

        $timeslotsBookedStatus = $checkAvailability
            ? $this->manager->isTimeslotsFullyBookedOn($reducedTimeslots, $selectedDate, $this->guest)
            : [];

        return $reducedTimeslots->map(function($dateTime, $index) use ($selectedDate, $selectedIndex, $checkAvailability, $timeslotsBookedStatus): stdClass {
            $slotDateTime = $selectedDate->copy()->setTimeFromTimeString($dateTime->format('H:i'));

            return (object)[
                'dateTime' => $dateTime,
                // Keyed as the booking manager lists fully booked slots: the selected date at the slot's time, 'Y-m-d H:i:s'.
                // Without table checks, only the location's guest limit can make a slot full.
                'fullyBooked' => $checkAvailability
                    ? in_array($slotDateTime->toDateTimeString(), $timeslotsBookedStatus)
                    : $this->manager->isGuestLimitReached($slotDateTime, (int)$this->guest),
                'isSelected' => $selectedIndex === $index,
            ];
        });
    }

    #[Computed]
    public function floorPlan(): array
    {
        if (!$this->tableSelectionEnabled() || !$this->date || !$this->time) {
            return ['areas' => [], 'attributes' => [], 'selectedTableId' => null];
        }

        return $this->manager->tableSelection()->floorPlanFor(
            $this->selectedDateTime(), (int)$this->guest, $this->tableHoldToken(),
        );
    }

    #[Computed]
    public function selectedTable(): ?array
    {
        if (!$this->tableId) {
            return null;
        }

        return collect($this->floorPlan['areas'] ?? [])
            ->flatMap(fn(array $area) => $area['tables'])
            ->firstWhere('id', $this->tableId);
    }

    public function tableSelectionEnabled(): bool
    {
        /** @var LocationAction $location */
        $location = Location::current();

        return $location->shouldAllowTableSelection();
    }

    protected function tableHoldToken(): string
    {
        return TableSelection::holdToken();
    }

    protected function selectedDateTime(): Carbon
    {
        return make_carbon($this->date.' '.$this->time);
    }

    protected function releaseTable(): void
    {
        if ($this->tableSelectionEnabled()) {
            $this->manager->tableSelection()->release($this->tableHoldToken());
        }

        $this->tableId = null;
    }

    #[Computed]
    public function disabledDaysOfWeek(): array
    {
        return [];
    }

    protected function prepareProps(): void
    {
        /** @var LocationAction $location */
        $location = Location::current();

        $this->minGuestSize = $location->getMinReservationGuestCount() ?: $this->minGuestSize;
        $this->maxGuestSize = $location->getMaxReservationGuestCount() ?: $this->maxGuestSize;
        $this->guest ??= $this->minGuestSize;
        $this->date ??= $this->startDate->format('Y-m-d');

        if ($customer = Auth::customer()) {
            $this->form->firstName = $customer->first_name;
            $this->form->lastName = $customer->last_name;
            $this->form->email = $customer->email;
            $this->form->telephone = $customer->telephone;
        }
    }

    protected function prepareDates(): void
    {
        $bookingDates = $this->bookingDates();

        $this->dates = $bookingDates['dates'];
        $this->disabledDates = $bookingDates['disabledDates'];
        $this->startDate = $bookingDates['startDate'];
        $this->endDate = $bookingDates['endDate'];
    }

    /**
     * The bookable dates and the booking window, worked out from the location's
     * advance booking settings and opening schedule.
     *
     * @return array{dates: list<Carbon>, disabledDates: list<string>, startDate: Carbon, endDate: Carbon}
     */
    protected function bookingDates(): array
    {
        /** @var LocationAction $location */
        $location = Location::current();

        $start = now()->addDays($location->getMinReservationAdvanceTime())->startOfDay();
        $end = now()->addDays($location->getMaxReservationAdvanceTime())->endOfDay();

        $dates = [];
        $disabledDates = [];
        $schedule = $this->manager->getSchedule();
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if (count($schedule->forDate($date)) > 0) {
                $dates[] = $date->copy();
            } else {
                $disabledDates[] = $date->toDateString();
            }
        }

        return [
            'dates' => $dates,
            'disabledDates' => $disabledDates,
            'startDate' => $dates !== [] ? $dates[0]->copy() : $start,
            'endDate' => $dates !== [] ? $dates[count($dates) - 1]->copy() : $end,
        ];
    }

    /**
     * The minimum and maximum guest size: the location's own limits, or the
     * component's configured ones when the location sets none.
     *
     * @return array{int, int}
     */
    protected function guestSizeLimits(): array
    {
        /** @var LocationAction $location */
        $location = Location::current();

        return [
            (int)($location->getMinReservationGuestCount() ?: $this->minGuestSize),
            (int)($location->getMaxReservationGuestCount() ?: $this->maxGuestSize),
        ];
    }

    protected function selectedDate(): ?Carbon
    {
        $date = is_string($this->date)
            ? rescue(fn(): ?Carbon => Carbon::createFromFormat('!Y-m-d', $this->date), null, false)
            : null;

        return $date && $date->format('Y-m-d') === $this->date ? $date : null;
    }

    /**
     * Checks the chosen date against the bookable dates, and the chosen time (when
     * there is one) against that date's time slots.
     *
     * @return array<string, string>
     */
    protected function bookingDateTimeErrors(): array
    {
        if (!($date = $this->selectedDate()) instanceof Carbon) {
            return [];
        }

        $bookingDates = $this->bookingDates();

        if ($date->lt($bookingDates['startDate']->copy()->startOfDay()) || $date->gt($bookingDates['endDate'])) {
            return ['date' => sprintf('Date must be between %s and %s',
                $bookingDates['startDate']->isoFormat(lang('igniter::system.moment.date_format')),
                $bookingDates['endDate']->isoFormat(lang('igniter::system.moment.date_format')),
            )];
        }

        if (in_array($date->toDateString(), $bookingDates['disabledDates'], true)) {
            return ['date' => lang('igniter.orange::default.booking.alert_date_unavailable')];
        }

        if (!$this->time || !preg_match('/^\d{2}:\d{2}$/', $this->time)) {
            return [];
        }

        $isTimeslot = collect($this->manager->makeTimeSlots($date->copy()))
            ->contains(fn($dateTime): bool => make_carbon($dateTime)->format('H:i') === $this->time);

        return $isTimeslot ? [] : ['time' => lang('igniter.orange::default.booking.alert_time_unavailable')];
    }
}
