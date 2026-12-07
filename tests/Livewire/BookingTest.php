<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire;

use Exception;
use Igniter\Cart\Classes\AbstractOrderType;
use Igniter\Local\Facades\Location;
use Igniter\Local\Models\Location as LocationModel;
use Igniter\Local\Models\WorkingHour;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Livewire\Booking;
use Igniter\Reservation\Models\DiningArea;
use Igniter\Reservation\Models\DiningTable;
use Igniter\Reservation\Models\Reservation;
use Igniter\Reservation\Models\ReservationTableHold;
use Igniter\User\Models\Customer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function(): void {
    $this->location = LocationModel::factory()->create();
    $orderTypeMock = $this->mock(AbstractOrderType::class);
    $orderTypeMock->shouldReceive('getSchedule')->andReturn($this->location->newWorkingSchedule(LocationModel::DELIVERY, 5));
    $orderTypeMock->shouldReceive('getCode')->andReturn(LocationModel::DELIVERY);
    Location::shouldReceive('current')->andReturn($this->location);
    Location::shouldReceive('getOrderType')->andReturn($orderTypeMock);
});

it('initialize component correctly', function(): void {
    $component = new Booking;

    expect(class_uses_recursive($component))
        ->toContain(ConfigurableComponent::class, UsesPage::class)
        ->and(Booking::STEP_PICKER)->toBe('picker')
        ->and(Booking::STEP_TIMESLOT)->toBe('timeslot')
        ->and(Booking::STEP_BOOKING)->toBe('booking')
        ->and($component->useCalendarView)->toBeTrue()
        ->and($component->telephoneIsRequired)->toBeTrue()
        ->and($component->weekStartOn)->toBe(0)
        ->and($component->minGuestSize)->toBe(2)
        ->and($component->maxGuestSize)->toBe(20)
        ->and($component->noOfSlots)->toBe(6)
        ->and($component->successPage)->toBe('reservation.success')
        ->and($component->calendarLocale)->toBeNull()
        ->and($component->pickerStep)->toBe('start')
        ->and($component->date)->toBeNull()
        ->and($component->guest)->toBeNull()
        ->and($component->time)->toBeNull();
});

it('returns correct component meta', function(): void {
    $meta = Booking::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::booking')
        ->and($meta['name'])->toBe('igniter.orange::default.component_booking_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_booking_desc');
});

it('defines properties correctly', function(): void {
    $component = new Booking;
    $properties = $component->defineProperties();

    expect(array_keys($properties))->toContain(
        'useCalendarView',
        'weekStartOn',
        'minGuestSize',
        'maxGuestSize',
        'noOfSlots',
        'telephoneIsRequired',
        'successPage',
    );
});

it('mounts as customer correctly', function(): void {
    app()->setLocale('fr');
    $this->customer = Customer::factory()->create();
    $component = Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(Booking::class)
        ->assertNotSet('startDate', null)
        ->assertNotSet('endDate', null)
        ->assertNotSet('guest', null)
        ->assertNotSet('date', null)
        ->assertSet('form.firstName', $this->customer->first_name)
        ->assertSet('form.lastName', $this->customer->last_name)
        ->assertSet('form.email', $this->customer->email)
        ->assertSet('form.telephone', $this->customer->telephone);

    expect($component->get('guest'))->toBe($component->get('minGuestSize'));
});

it('mounts as guest correctly', function(): void {
    $component = Livewire::test(Booking::class)
        ->assertNotSet('startDate', null)
        ->assertNotSet('endDate', null)
        ->assertNotSet('guest', null)
        ->assertNotSet('date', null)
        ->assertSet('form.firstName', null)
        ->assertSet('form.lastName', null)
        ->assertSet('form.email', null)
        ->assertSet('form.telephone', null);

    expect($component->get('guest'))->toBe($component->get('minGuestSize'));
});

it('updates date and reset timeslots', function(): void {
    $component = Livewire::test(Booking::class);

    expect($component->get('timeslots')->isNotEmpty())->toBeTrue();

    $component->set('date', '2022-12-31');

    expect($component->get('timeslots')->isEmpty())->toBeTrue();
});

it('returns reduced timeslots', function(): void {
    $component = Livewire::test(Booking::class);
    expect($component->get('reducedTimeslots'))->toHaveLength($component->get('noOfSlots'));

    $this->location->settings()->create([
        'item' => 'booking',
        'data' => ['auto_allocate_table' => 0],
    ]);
    $this->location->refresh();

    $component = Livewire::test(Booking::class);
    expect($component->get('reducedTimeslots'))->toHaveLength($component->get('noOfSlots'));
});

it('returns disabled dates', function(): void {
    Location::current()->reloadRelations();

    WorkingHour::query()
        ->where('type', LocationModel::OPENING)
        ->where('weekday', 1)
        ->update(['status' => 0]);

    $component = Livewire::test(Booking::class);

    expect($component->get('disabledDates'))->not->toBeEmpty();
});

it('returns available dates', function(): void {
    Location::current()->reloadRelations();

    $component = Livewire::test(Booking::class);

    expect($component->get('dates'))->toHaveCount(29);
});

it('saves and validate booking', function(): void {
    Livewire::test(Booking::class)
        ->set('guest', 5)
        ->set('date', '2022-12-31')
        ->set('time', '12:00')
        ->call('onSave')
        ->assertSet('pickerStep', Booking::STEP_TIMESLOT);
});

it('selects time and move to booking step', function(): void {
    Livewire::test(Booking::class)
        ->set('guest', 5)
        ->set('date', '2022-12-31')
        ->set('time', '12:00')
        ->call('onSelectTime', '12:00')
        ->assertSet('pickerStep', Booking::STEP_BOOKING);
});

it('completes booking and reset', function(): void {
    $diningArea = DiningArea::factory()->create(['location_id' => $this->location->getKey()]);
    DiningTable::factory()->create(['dining_area_id' => $diningArea->getKey(), 'min_capacity' => 2, 'max_capacity' => 6]);

    Livewire::test(Booking::class)
        ->set('guest', 5)
        ->set('date', now()->addDays(4)->toDateString())
        ->set('time', '12:00')
        ->set('form.firstName', 'John')
        ->set('form.lastName', 'Doe')
        ->set('form.email', 'john@email.com')
        ->set('form.telephone', '1234567890')
        ->call('onComplete')
        ->assertRedirect()
        ->assertSet('guest', null)
        ->assertSet('date', null)
        ->assertSet('time', null);
});

it('handles booking validation failure when guest number is not within allowed guest numbers', function(): void {
    Livewire::test(Booking::class)
        ->set('guest', 25)
        ->set('date', now()->addDays(4)->toDateString())
        ->set('time', '12:00')
        ->set('form.firstName', 'John')
        ->set('form.lastName', 'Doe')
        ->set('form.email', 'john@email.com')
        ->set('form.telephone', '1234567890')
        ->call('onComplete')
        ->assertHasErrors('form.guest')
        ->assertDispatched('booking::alert');
});

it('handles booking validation failure when selected date is not within bookable dates', function(): void {
    Livewire::test(Booking::class)
        ->set('guest', 5)
        ->set('date', '2022-12-31')
        ->set('time', '12:00')
        ->set('form.firstName', 'John')
        ->set('form.lastName', 'Doe')
        ->set('form.email', 'john@email.com')
        ->set('form.telephone', '1234567890')
        ->call('onComplete')
        ->assertHasErrors('form.date')
        ->assertDispatched('booking::alert');
});

it('handles booking validation failure when selected time is not properly formatted', function(): void {
    Livewire::test(Booking::class)
        ->set('guest', 5)
        ->set('date', now()->addDays(4)->toDateString())
        ->set('time', '120:00')
        ->set('form.firstName', 'John')
        ->set('form.lastName', 'Doe')
        ->set('form.email', 'john@email.com')
        ->set('form.telephone', '1234567890')
        ->call('onComplete')
        ->assertHasErrors('form.time')
        ->assertDispatched('booking::alert');
});

it('handles booking failure gracefully when acquiring lock fails', function(): void {
    $date = now()->addDays(4)->toDateString();
    $lockKey = 'booking-reservation-lock-'.md5($this->location->getKey().$date.'12:00');
    DB::shouldReceive('select')
        ->with('SELECT GET_LOCK(?, ?) as acquired', [$lockKey, 5])
        ->times(5)
        ->andReturn([(object)['acquired' => 0]]); // Lock not acquired

    DB::shouldReceive('beginTransaction')->times(5);
    DB::shouldReceive('rollBack')->times(5);

    Livewire::test(Booking::class)
        ->set('guest', 5)
        ->set('date', $date)
        ->set('time', '12:00')
        ->set('form.firstName', 'John')
        ->set('form.lastName', 'Doe')
        ->set('form.email', 'john@email.com')
        ->set('form.telephone', '1234567890')
        ->call('onComplete')
        ->assertDispatched('booking::alert');
});

it('handles booking failure gracefully when booking query fails', function(): void {
    $date = now()->addDays(4)->toDateString();
    $lockKey = 'booking-reservation-lock-'.md5($this->location->getKey().$date.'12:00');
    DB::shouldReceive('select')
        ->with('SELECT GET_LOCK(?, ?) as acquired', [$lockKey, 5])
        ->andThrow(new QueryException('mysql', 'SELECT GET_LOCK(?, ?) as acquired', [], new Exception('Query failed', 1000)));

    DB::shouldReceive('beginTransaction')->times(5);
    DB::shouldReceive('rollBack')->times(5);
    DB::shouldReceive('select')->with('SELECT RELEASE_LOCK(?)', [$lockKey])->times(4);

    $this->expectException(QueryException::class);

    Livewire::test(Booking::class)
        ->set('guest', 5)
        ->set('date', $date)
        ->set('time', '12:00')
        ->set('form.firstName', 'John')
        ->set('form.lastName', 'Doe')
        ->set('form.email', 'john@email.com')
        ->set('form.telephone', '1234567890')
        ->call('onComplete')
        ->assertDispatched('booking::alert');
});

it('handles booking failure gracefully when booking deadlock is detected', function(): void {
    $date = now()->addDays(4)->toDateString();
    $lockKey = 'booking-reservation-lock-'.md5($this->location->getKey().$date.'12:00');
    DB::shouldReceive('select')
        ->with('SELECT GET_LOCK(?, ?) as acquired', [$lockKey, 5])
        ->andThrow(new QueryException('mysql', 'SELECT GET_LOCK(?, ?) as acquired', [], new Exception('Deadlock detected', 1213)));
    DB::shouldReceive('beginTransaction')->times(5);
    DB::shouldReceive('rollBack')->times(5);

    $this->expectException(QueryException::class);

    Livewire::test(Booking::class)
        ->set('guest', 5)
        ->set('date', $date)
        ->set('time', '12:00')
        ->set('form.firstName', 'John')
        ->set('form.lastName', 'Doe')
        ->set('form.email', 'john@email.com')
        ->set('form.telephone', '1234567890')
        ->call('onComplete')
        ->assertDispatched('booking::alert');
});

function enableTableSelection(LocationModel $location): DiningTable
{
    $location->settings()->create([
        'item' => 'booking',
        'data' => ['allow_table_selection' => 1, 'auto_allocate_table' => 1, 'stay_time' => 60, 'table_hold_minutes' => 10],
    ]);
    $location->reloadRelations('settings');

    $diningArea = DiningArea::factory()->create(['location_id' => $location->getKey()]);

    return DiningTable::factory()->create([
        'dining_area_id' => $diningArea->getKey(),
        'name' => 'Window',
        'min_capacity' => 2,
        'max_capacity' => 6,
        'is_selectable' => true,
    ]);
}

it('skips the table step when table selection is off', function(): void {
    Livewire::test(Booking::class)
        ->set('guest', 4)
        ->set('date', now()->addDays(4)->toDateString())
        ->call('onSelectTime', '12:00')
        ->assertSet('pickerStep', Booking::STEP_BOOKING);
});

it('falls back to the timeslot step when a table step link is opened with table selection off', function(): void {
    Livewire::withQueryParams(['step' => Booking::STEP_TABLE])
        ->test(Booking::class)
        ->assertSet('pickerStep', Booking::STEP_TIMESLOT);
});

it('keeps the table step from the link when table selection is on', function(): void {
    enableTableSelection($this->location);

    Livewire::withQueryParams(['step' => Booking::STEP_TABLE])
        ->test(Booking::class)
        ->assertSet('pickerStep', Booking::STEP_TABLE);
});

it('shows the table step with the floor plan when table selection is on', function(): void {
    $table = enableTableSelection($this->location);

    Livewire::test(Booking::class)
        ->set('guest', 4)
        ->set('date', now()->addDays(4)->toDateString())
        ->call('onSelectTime', '12:00')
        ->assertSet('pickerStep', Booking::STEP_TABLE)
        ->assertSee(lang('igniter.orange::default.booking.text_table_heading'))
        ->assertSee('table-option-'.$table->getKey())
        ->assertSee(lang('igniter.orange::default.booking.button_no_preference'));
});

it('holds the chosen table and books it', function(): void {
    $table = enableTableSelection($this->location);

    Livewire::test(Booking::class)
        ->set('guest', 4)
        ->set('date', $date = now()->addDays(4)->toDateString())
        ->call('onSelectTime', '12:00')
        ->call('onSelectTable', $table->getKey())
        ->assertHasNoErrors()
        ->assertSet('tableId', $table->getKey())
        ->assertSet('pickerStep', Booking::STEP_BOOKING)
        ->assertSee(lang('igniter.orange::default.booking.text_selected_table'))
        ->set('form.firstName', 'John')
        ->set('form.lastName', 'Doe')
        ->set('form.email', 'john@email.com')
        ->set('form.telephone', '1234567890')
        ->call('onComplete')
        ->assertRedirect();

    $reservation = Reservation::query()->where('email', 'john@email.com')->firstOrFail();

    expect($reservation->tables->pluck('id')->all())->toBe([$table->getKey()])
        ->and(ReservationTableHold::query()->count())->toBe(0);
});

it('shows an error when the chosen table is held by someone else', function(): void {
    $table = enableTableSelection($this->location);
    $date = now()->addDays(4)->toDateString();

    ReservationTableHold::factory()->create([
        'location_id' => $this->location->getKey(),
        'dining_table_id' => $table->getKey(),
        'token' => 'someone-else',
        'start_at' => make_carbon($date.' 12:00'),
        'end_at' => make_carbon($date.' 13:00'),
    ]);

    Livewire::test(Booking::class)
        ->set('guest', 4)
        ->set('date', $date)
        ->call('onSelectTime', '12:00')
        ->call('onSelectTable', $table->getKey())
        ->assertHasErrors('tableId')
        ->assertSet('tableId', null)
        ->assertSet('pickerStep', Booking::STEP_TABLE);
});

it('returns to the table step when the chosen table is taken before confirming', function(): void {
    $table = enableTableSelection($this->location);
    $date = now()->addDays(4)->toDateString();

    $component = Livewire::test(Booking::class)
        ->set('guest', 4)
        ->set('date', $date)
        ->call('onSelectTime', '12:00')
        ->call('onSelectTable', $table->getKey());

    // Hold expires and another customer books the table
    ReservationTableHold::query()->delete();
    Reservation::factory()->create([
        'location_id' => $this->location->getKey(),
        'reserve_date' => $date,
        'reserve_time' => '12:00:00',
        'duration' => 60,
        'guest_num' => 2,
        'status_id' => 1,
        'tables' => [$table->getKey()],
    ]);

    $component
        ->set('form.firstName', 'John')
        ->set('form.lastName', 'Doe')
        ->set('form.email', 'john@email.com')
        ->set('form.telephone', '1234567890')
        ->call('onComplete')
        ->assertNoRedirect()
        ->assertHasErrors('tableId')
        ->assertSet('pickerStep', Booking::STEP_TABLE);

    expect(Reservation::query()->where('email', 'john@email.com')->exists())->toBeFalse();
});

it('lets the customer skip choosing a table', function(): void {
    enableTableSelection($this->location);

    Livewire::test(Booking::class)
        ->set('guest', 4)
        ->set('date', now()->addDays(4)->toDateString())
        ->call('onSelectTime', '12:00')
        ->call('onSkipTable')
        ->assertSet('tableId', null)
        ->assertSet('pickerStep', Booking::STEP_BOOKING)
        ->assertSee(lang('igniter.orange::default.booking.text_no_preference_selected'))
        ->call('onChangeTable')
        ->assertSet('pickerStep', Booking::STEP_TABLE);
});
