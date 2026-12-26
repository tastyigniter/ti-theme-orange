<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire;

use Exception;
use Igniter\Cart\Classes\CartManager;
use Igniter\Cart\Classes\CheckoutForm;
use Igniter\Cart\Classes\OrderManager;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Support\Facades\File;
use Igniter\Flame\Traits\EventEmitter;
use Igniter\Local\Facades\Location;
use Igniter\Local\Models\Location as LocationModel;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Actions\EnsureUniqueProcess;
use Igniter\System\Facades\Assets;
use Igniter\User\Facades\Auth;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;
use Livewire\Livewire;
use Throwable;

/**
 * Checkout component
 *
 * @property-read Collection $paymentGateways
 */
final class Checkout extends Component
{
    use ConfigurableComponent;
    use EventEmitter;
    use UsesPage;

    public const string STEP_DETAILS = 'details';

    public const string STEP_PAY = 'pay';

    protected const array DELIVERY_ADDRESS_KEYS = ['address_1', 'address_2', 'city', 'state', 'postcode', 'country_id'];

    /** Whether to use a two-page checkout */
    #[Locked]
    public bool $isTwoPageCheckout = false;

    /** Whether to display the telephone form field */
    #[Locked]
    public bool $hideTelephoneField = false;

    /** Whether to display the comment form field */
    #[Locked]
    public bool $hideCommentField = false;

    /** Whether to display the delivery comment form field */
    #[Locked]
    public bool $hideDeliveryCommentField = false;

    /** Whether the telephone field should be required */
    #[Locked]
    public bool $telephoneIsRequired = true;

    /** The permalink slug for the agree checkout terms page */
    #[Locked]
    public string $agreeTermsSlug = 'terms-and-conditions';

    /** The checkout page */
    #[Locked]
    public string $menusPage = 'local.menus';

    /** The checkout page */
    #[Locked]
    public string $checkoutPage = 'checkout.checkout';

    /** Page to redirect to when checkout is successful */
    #[Locked]
    public string $successPage = 'checkout.success';

    #[Url(as: 'step')]
    public string $checkoutStep = 'details';

    public array $fields = [];

    protected CheckoutForm $checkoutForm;

    protected CartManager $cartManager;

    protected OrderManager $orderManager;

    protected ?Order $order = null;

    /**
     * Keys that only came from the submitted payment fields. They reach the payment
     * gateway but are never written to the order.
     *
     * @var array<int, string>
     */
    protected array $paymentOnlyFieldKeys = [];

    /**
     * Names of the fields defined in the checkout fields config, before any were removed.
     *
     * @var array<int, string>
     */
    protected array $configuredFieldNames = [];

    public static function componentMeta(): array
    {
        return [
            'code' => 'igniter-orange::checkout',
            'name' => 'igniter.orange::default.component_checkout_title',
            'description' => 'igniter.orange::default.component_checkout_desc',
        ];
    }

    public function defineProperties(): array
    {
        return [
            'isTwoPageCheckout' => [
                'label' => 'Use two-page checkout.',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'hideTelephoneField' => [
                'label' => 'Display the telephone checkout field.',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'hideCommentField' => [
                'label' => 'Display the comment checkout field',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'hideDeliveryCommentField' => [
                'label' => 'Display the delivery comment checkout field',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'telephoneIsRequired' => [
                'label' => 'Require telephone number for checkout',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'agreeTermsSlug' => [
                'label' => 'Static page for the checkout terms and conditions',
                'type' => 'select',
                'options' => self::getStaticPageOptions(...),
                'comment' => 'If set, require customers to agree to terms before checkout',
                'validationRule' => 'sometimes|alpha_dash',
            ],
            'menusPage' => [
                'label' => 'Page to redirect to when checkout is unavailable.',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
            'checkoutPage' => [
                'label' => 'Page to redirect to when checkout fails',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
            'successPage' => [
                'label' => 'Page to redirect to when checkout is successful',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
        ];
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.checkout', [
            'customer' => Auth::customer(),
            'order' => $order = $this->getOrder(),
            'locationCurrent' => Location::current(),
            'locationOrderType' => Location::getOrderTypes()->get($order->order_type),
        ]);
    }

    public function mount()
    {
        // With no location open for orders there is no order to check out
        if (!Location::current()) {
            flash()->error(lang('igniter.local::default.alert_location_required'));
            $this->skipRender();

            return $this->redirect(page_url('home'));
        }

        if (!is_null($order = $this->isOrderMarkedAsProcessed())) {
            return $this->redirect($order->getUrl($this->successPage));
        }

        if (!is_null($this->checkCheckoutSecurity())) {
            return $this->redirect(restaurant_url($this->menusPage));
        }

        Assets::addJs('igniter-orange::/js/checkout.js', 'checkout-js');

        foreach ($this->paymentGateways as $paymentGateway) {
            $paymentGateway->beforeRenderPaymentForm($paymentGateway, controller());
        }

        foreach ($this->checkoutForm->getFields() as $field) {
            $this->fields[$field->fieldName] = $field->value;
        }

        $this->prepareDeliveryAddress();

        return null;
    }

    public function boot(): void
    {
        $this->orderManager = resolve(OrderManager::class);
        $this->cartManager = resolve(CartManager::class);

        // The form is built from the order, which needs a location: mount() sends the customer home without one
        if (Location::current()) {
            $this->initForm();
        }
    }

    #[Computed]
    public function cartTotal(): string
    {
        return currency_format($this->cartManager->getCart()->total());
    }

    #[Computed]
    public function formTabFields(string $tab): array
    {
        return array_get($this->checkoutForm->getTab('primary'), $tab, []);
    }

    #[Computed]
    public function paymentGateways()
    {
        return number_format($this->getOrder()->order_total, 2) > 0
            ? $this->orderManager->getPaymentGateways()
            : collect();
    }

    #[On('checkout::validate')]
    public function onValidate()
    {
        if ($this->checkCheckoutSecurity()) {
            return $this->redirect(restaurant_url($this->menusPage));
        }

        if (!is_null($order = $this->isOrderMarkedAsProcessed())) {
            return $this->redirect($order->getUrl($this->successPage));
        }

        $order = $this->getOrder();

        $this->prepareDeliveryAddress();

        $data = $this->validateCheckout($order);

        $this->orderManager->saveOrder($order, $this->orderAttributes($data));

        $this->dispatch('checkout::validated');

        return null;
    }

    #[On('checkout::confirm')]
    public function onConfirm()
    {
        if ($this->checkCheckoutSecurity()) {
            return $this->redirect(restaurant_url($this->menusPage));
        }

        if (!is_null($order = $this->isOrderMarkedAsProcessed())) {
            return $this->redirect($order->getUrl($this->successPage));
        }

        $order = $this->getOrder();

        $this->prepareDeliveryAddress();

        $data = $this->validateCheckout($order);

        $data['cancelPage'] = $this->checkoutPage;
        $data['successPage'] = $this->successPage;

        try {
            $lockKey = 'checkout::confirm-'.md5($order->location_id.'-'.$order->order_date.$order->order_time.'-'.$order->order_type);
            resolve(EnsureUniqueProcess::class)->attemptWithLock($lockKey, function() use ($data, $order): void {
                $this->orderManager->saveOrder($order, $this->orderAttributes($data));
            });

            if ($this->isInitialCheckoutStep()) {
                return $this->redirect(Livewire::originalUrl().'?step='.self::STEP_PAY);
            }

            if (($redirect = $this->orderManager->processPayment($order, $data)) === false) {
                return null;
            }

            if ($redirect instanceof RedirectResponse || $redirect instanceof Redirector) {
                return $redirect;
            }

            return $this->redirect($order->getUrl($this->successPage));
        } catch (Exception $ex) {
            $errorFieldName = $this->isInitialCheckoutStep() ? 'fields.comment' : 'fields.payment';

            throw ValidationException::withMessages([$errorFieldName => $ex->getMessage()]);
        }
    }

    #[On('checkout::choose-payment')]
    public function onChoosePayment($code): void
    {
        throw_unless($code, ValidationException::withMessages([
            'fields.payment' => lang('igniter.cart::default.checkout.error_invalid_payment'),
        ]));

        throw_unless($payment = $this->orderManager->getPayment($code), ValidationException::withMessages([
            'fields.payment' => lang('igniter.cart::default.checkout.error_invalid_payment'),
        ]));

        // An order that is already paid keeps its payment method and total
        if (!is_null($order = $this->isOrderMarkedAsProcessed())) {
            $this->redirect($order->getUrl($this->successPage));

            return;
        }

        $this->fields['payment'] = $code;
        $this->checkoutForm->getField('payment')->value = $code;
        $this->orderManager->applyCurrentPaymentFee($payment->code);

        $cartTotal = $this->cartManager->getCart()->total();

        if ($this->order->payment !== $code || $this->order->order_total !== $cartTotal) {
            $this->saveOrderPayment($this->order, $code);
        }

        $this->order = null;
    }

    /**
     * The gateway charges the order total, so the total is only saved together with the
     * items it was calculated from: the cart may have changed since the order was saved.
     */
    protected function saveOrderPayment(Order $order, string $code): void
    {
        DB::transaction(function() use ($order, $code): void {
            // Paid in the meantime, such as by a gateway webhook
            if (Order::whereKey($order->getKey())->lockForUpdate()->value('processed')) {
                return;
            }

            $order->releaseStockReservation();
            $order->updateQuietly(['payment' => $code]);
            $order->addOrderMenus($this->cartManager->getCart()->content()->all());
            $order->addOrderTotals($this->orderManager->getCartTotals());
        }, 3);
    }

    #[On('checkout::delete-payment-profile')]
    public function onDeletePaymentProfile($code)
    {
        $customer = Auth::customer();
        $payment = $this->orderManager->getPayment($code);

        throw_if(!$payment, ValidationException::withMessages([
            'fields.payment' => lang('igniter.cart::default.checkout.error_invalid_payment'),
        ]));

        throw_if(!$payment->paymentProfileExists($customer), ValidationException::withMessages([
            'fields.payment' => lang('igniter.cart::default.checkout.error_payment_profile_not_found'),
        ]));

        $payment->deletePaymentProfile($customer);

        return redirect()->back();
    }

    protected function getOrder(): Order
    {
        if (!is_null($this->order)) {
            return $this->order;
        }

        return $this->order = $this->orderManager->loadOrder();
    }

    protected function checkCheckoutSecurity(): ?bool
    {
        try {
            $this->cartManager->validateContents();

            $this->orderManager->validateCustomer(Auth::getUser());

            $this->cartManager->validateLocation();

            $this->cartManager->validateOrderTime();

            if ($this->cartManager->cartTotalIsBelowMinimumOrder()) {
                throw new ApplicationException(sprintf(lang('igniter.cart::default.alert_min_order_total'),
                    currency_format(resolve('location')->minimumOrderTotal())));
            }

            if ($this->cartManager->deliveryChargeIsUnavailable()) {
                throw new ApplicationException(lang('igniter.local::default.alert_delivery_area_unavailable'));
            }

            Event::dispatch('igniter.orange.checkCheckoutSecurity');

            return null;
        } catch (Exception $ex) {
            // Every caller redirects to the menu page, so keep the message for that request
            flash()->warning($ex->getMessage());

            return true;
        }
    }

    protected function validateCheckout(Order $order)
    {
        $rules = $this->checkoutForm->validationRules();
        $messages = $this->checkoutForm->validationMessages();
        $attributes = $this->checkoutForm->validationAttributes();

        if (!$this->agreeTermsSlug || $this->isInitialCheckoutStep()) {
            $rules = array_except($rules, ['fields.termsAgreed']);
        }

        // A field removed from the form (hidden by a setting, by the order type or by an
        // extension) is not validated, so a value submitted for it is never saved.
        $removedFieldNames = array_diff($this->configuredFieldNames, array_keys($this->checkoutForm->getFields()));
        $rules = array_except($rules, array_map(fn(string $name): string => 'fields.'.$name, $removedFieldNames));

        $this->withValidator(function($validator) use ($order): void {
            $validator->after(function($validator) use ($order): void {
                if ($order->isDeliveryType()) {
                    if (Location::requiresUserPosition()) {
                        rescue(function(): void {
                            $this->orderManager->validateDeliveryAddress(array_only($this->fields, [
                                'address_1', 'city', 'state', 'postcode', 'country',
                            ]));
                        }, function(Throwable $ex) use ($validator): void {
                            $validator->errors()->add('delivery_address', $ex->getMessage());
                        });
                    } elseif (blank(array_get($this->fields, 'address_1'))) {
                        // The delivery area restriction is disabled, so the address is
                        // deliberately not geocoded or area-checked. It must still exist:
                        // a delivery order without a street address cannot be delivered.
                        $validator->errors()->add('delivery_address', lang('igniter.local::default.alert_missing_street_address'));
                    }
                }

                if ($this->fields['payment'] && !$this->orderManager->getPayment($this->fields['payment'])) {
                    $validator->errors()->add('fields.payment', lang('igniter.cart::default.checkout.error_invalid_payment'));
                }
            });
        });

        $data = $this->validate($rules, $messages, $attributes);
        $paymentFields = (array)array_pull($data, 'fields.payment_fields', []);
        $orderData = array_merge(
            $this->checkoutFieldData(),
            array_pull($data, 'fields', []),
            $data,
        );

        // Only delivery orders have a driver note, so clear one kept from an earlier delivery attempt.
        if (!$order->isDeliveryType()) {
            $orderData['delivery_comment'] = null;
        }

        // Payment fields are for the payment gateway only, never the order record.
        $this->paymentOnlyFieldKeys = array_keys(array_diff_key($paymentFields, $orderData));

        $data = array_merge($paymentFields, $orderData);

        $this->orderManager->applyCurrentPaymentFee($this->fields['payment']);

        Event::dispatch('igniter.orange.validateCheckout', [$data, $order]);

        return $data;
    }

    protected function orderAttributes(array $data): array
    {
        return array_except($data, $this->paymentOnlyFieldKeys);
    }

    protected function checkoutFieldData(): array
    {
        $allowed = array_merge(
            array_keys($this->checkoutForm->getFields()),
            self::DELIVERY_ADDRESS_KEYS,
        );

        return array_only($this->fields, $allowed);
    }

    protected function isOrderMarkedAsProcessed(): ?Order
    {
        $order = $this->getOrder();

        return $order->isPaymentProcessed() ? $order : null;
    }

    protected function prepareDeliveryAddress(): void
    {
        if (!$this->getOrder()->isDeliveryType()) {
            return;
        }

        $userPosition = Location::userPosition();
        if ($userPosition && $userPosition->isValid()) {
            $this->fields['address_1'] = $userPosition->getStreetNumber().' '.$userPosition->getStreetName();
            $this->fields['city'] = $userPosition->getSubLocality();
            $this->fields['state'] = $userPosition->getLocality();
            $this->fields['postcode'] = $userPosition->getPostalCode();
            $this->fields['country_id'] = array_get(countries('country_id', 'iso_code_2'),
                $userPosition->getCountryCode(), LocationModel::getDefaultKey());
        }
    }

    protected function isInitialCheckoutStep(): bool
    {
        return $this->isTwoPageCheckout && $this->checkoutStep !== self::STEP_PAY;
    }

    protected function formExtendFieldsBefore(CheckoutForm $checkoutForm): void
    {
        if ($this->agreeTermsSlug !== '' && $this->agreeTermsSlug !== '0') {
            $checkoutForm->fields['termsAgreed']['placeholder'] = sprintf(
                lang('igniter.cart::default.checkout.label_terms'), url($this->agreeTermsSlug),
            );
        } else {
            unset($checkoutForm->fields['termsAgreed'], $this->fields['termsAgreed']);
        }

        if ($this->hideTelephoneField) {
            unset($checkoutForm->fields['telephone'], $this->fields['telephone']);
        }

        if ($this->hideCommentField) {
            unset($checkoutForm->fields['comment'], $this->fields['comment']);
        }

        if ($this->hideDeliveryCommentField || !$this->getOrder()->isDeliveryType()) {
            unset($checkoutForm->fields['delivery_comment'], $this->fields['delivery_comment']);
        }
    }

    protected function formExtendFields(CheckoutForm $checkoutForm, array $fields): void {}

    protected function initForm(): void
    {
        $config = File::getRequire(
            File::symbolizePath('igniter-orange::/models/checkoutfields.php'),
        );

        $config['model'] = $this->getOrder();
        $this->configuredFieldNames = array_keys($config['fields'] ?? []);
        $this->checkoutForm = resolve(CheckoutForm::class, ['config' => $config]);

        $this->checkoutForm->bindEvent('form.extendFieldsBefore', function(): void {
            $this->formExtendFieldsBefore($this->checkoutForm);
        });

        $this->checkoutForm->bindEvent('form.extendFields', function(array $fields): void {
            $this->formExtendFields($this->checkoutForm, $fields);
        });

        $this->checkoutForm->initialize();
    }
}
