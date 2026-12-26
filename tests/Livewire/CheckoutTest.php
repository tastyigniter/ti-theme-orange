<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire;

use Igniter\Cart\Classes\OrderManager;
use Igniter\Cart\Facades\Cart;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Geolite\Facades\Geocoder;
use Igniter\Flame\Geolite\Model\Location as GeoliteLocation;
use Igniter\Flame\Traits\EventEmitter;
use Igniter\Local\Facades\Location as LocationFacade;
use Igniter\Local\Models\Location;
use Igniter\Local\Models\LocationArea;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Actions\EnsureUniqueProcess;
use Igniter\Orange\Livewire\Checkout;
use Igniter\PayRegister\Classes\BasePaymentGateway;
use Igniter\PayRegister\Concerns\WithPaymentProfile;
use Igniter\PayRegister\Models\Payment;
use Igniter\PayRegister\Models\PaymentProfile;
use Igniter\PayRegister\Payments\Cod;
use Igniter\System\Facades\Assets;
use Igniter\User\Models\Customer;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportRedirects\Redirector;
use Livewire\Livewire;
use Override;
use stdClass;

function setupCheckout(): stdClass
{
    $location = Location::factory()->create();
    $menuItem = Menu::factory()->create();
    $cartItem = Cart::add([
        'id' => $menuItem->getKey(),
        'name' => 'Test Item',
        'price' => 10.00,
    ], 1);
    LocationFacade::setModel($location);

    // Set user delivery address
    LocationFacade::updateUserPosition(GeoliteLocation::createFromArray([
        'latitude' => 51.50987615,
        'longitude' => -0.1446716,
        'streetNumber' => '123',
        'streetName' => 'Main Street',
        'subLocality' => 'Suburb',
        'locality' => 'City',
        'postalCode' => '12345',
    ]));

    return (object)[
        'location' => $location,
        'cartItem' => $cartItem,
    ];
}

it('initialize component correctly', function(): void {
    $component = new Checkout;

    expect(class_uses_recursive($component))
        ->toContain(ConfigurableComponent::class, EventEmitter::class, UsesPage::class)
        ->and($component->isTwoPageCheckout)->toBeFalse()
        ->and($component->hideTelephoneField)->toBeFalse()
        ->and($component->hideCommentField)->toBeFalse()
        ->and($component->hideDeliveryCommentField)->toBeFalse()
        ->and($component->telephoneIsRequired)->toBeTrue()
        ->and($component->agreeTermsSlug)->toBe('terms-and-conditions')
        ->and($component->menusPage)->toBe('local.menus')
        ->and($component->checkoutPage)->toBe('checkout.checkout')
        ->and($component->successPage)->toBe('checkout.success')
        ->and($component->checkoutStep)->toBe('details');
});

it('returns correct component meta', function(): void {
    $meta = Checkout::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::checkout')
        ->and($meta['name'])->toBe('igniter.orange::default.component_checkout_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_checkout_desc');
});

it('defines properties correctly', function(): void {
    $component = new Checkout;
    $properties = $component->defineProperties();

    expect(array_keys($properties))->toContain(
        'isTwoPageCheckout',
        'hideTelephoneField',
        'hideCommentField',
        'hideDeliveryCommentField',
        'telephoneIsRequired',
        'agreeTermsSlug',
        'menusPage',
        'checkoutPage',
        'successPage',
    );
});

it('can mount and prepare props', function(): void {
    Event::fake(['igniter.orange.checkCheckoutSecurity']);
    $location = Location::factory()->create();
    $menuItem = Menu::factory()->create();
    LocationFacade::setModel($location);

    // Add a cart item
    Cart::add([
        'id' => $menuItem->getKey(),
        'name' => 'Test Item',
        'price' => 10.00,
    ], 1);

    Assets::shouldReceive('addJs')->once()->with('igniter-orange::/js/checkout.js', 'checkout-js');
    Assets::shouldReceive('clearInternalCache');
    // Set user delivery address
    $userPosition = GeoliteLocation::createFromArray([
        'latitude' => 51.50987615,
        'longitude' => -0.1446716,
        'streetNumber' => '123',
        'streetName' => 'Main Street',
        'subLocality' => 'Suburb',
        'locality' => 'City',
        'postalCode' => '12345',
    ]);
    LocationFacade::updateUserPosition($userPosition);

    Livewire::test(Checkout::class)
        ->assertSet('fields', fn($fields): bool => [
            'first_name', 'last_name', 'email', 'telephone',
            'comment', 'delivery_comment', 'payment', 'termsAgreed',
            'address_1', 'city', 'state', 'postcode', 'country_id',
        ] === array_keys($fields));

    Event::assertDispatched('igniter.orange.checkCheckoutSecurity');
});

it('sends the customer home when no location is open for orders', function(): void {
    LocationFacade::partialMock()->shouldReceive('current')->andReturnNull();

    Livewire::test(Checkout::class)
        ->assertRedirect(page_url('home'));

    expect(flash()->messages()->first()?->message)->toBe(lang('igniter.local::default.alert_location_required'));
});

it('mount redirects when order is already processed', function(): void {
    Event::fake([
        'igniter.orange.checkCheckoutSecurity',
        'admin.order.paymentProcessed',
        'admin.statusHistory.added',
    ]);
    setupCheckout();
    $order = resolve(OrderManager::class)->getOrder();
    $order->markAsPaymentProcessed();
    $order->updateOrderStatus(1);

    Livewire::test(Checkout::class)
        ->assertRedirect(page_url('checkout.success', ['hash' => $order->hash]));
});

it('mount redirects when checkout security checks fails', function(): void {
    Event::fake(['igniter.orange.checkCheckoutSecurity']);
    $result = setupCheckout();

    $area = LocationArea::factory()->create([
        'conditions' => [
            ['type' => 'above', 'amount' => -1, 'total' => 0, 'priority' => 1],
        ],
    ]);
    $result->location->delivery_areas()->save($area);
    LocationFacade::updateNearbyArea($area);

    Livewire::test(Checkout::class)
        ->assertRedirect(restaurant_url('local.menus'));

    // The reason is kept for the menu page the customer is sent to
    expect(flash()->messages()->first())->level->toBe('warning')
        ->message->toBe(lang('igniter.local::default.alert_delivery_area_unavailable'))
        ->and(property_exists(flash()->messages()->first(), 'now'))->toBeFalse();
});

it('onValidate fails validation when checkout security checks fails', function(): void {
    Event::fake(['igniter.orange.checkCheckoutSecurity']);
    $result = setupCheckout();

    $component = Livewire::test(Checkout::class);

    $result->location->settings()->create([
        'item' => Location::DELIVERY,
        'data' => ['min_order_amount' => 60],
    ]);
    $result->location->reloadRelations('settings');

    $component->dispatch('checkout::validate')
        ->assertRedirect(restaurant_url('local.menus'));

    expect(flash()->messages()->first())->message->toBe(sprintf(lang('igniter.cart::default.alert_min_order_total'),
        currency_format(60.00)));
});

it('onValidate redirects to success page when order is already processed', function(): void {
    Event::fake([
        'igniter.orange.checkCheckoutSecurity',
        'admin.order.paymentProcessed',
        'admin.statusHistory.added',
    ]);
    setupCheckout();
    $component = Livewire::test(Checkout::class);

    $order = resolve(OrderManager::class)->getOrder();
    $order->markAsPaymentProcessed();
    $order->updateOrderStatus(1);

    $component->dispatch('checkout::validate')
        ->assertRedirect(page_url('checkout.success', ['hash' => $order->hash]));
});

it('onValidate fails validation when selected payment is invalid', function(): void {
    setupCheckout();
    $order = Order::factory()->create([
        'order_type' => Location::COLLECTION,
        'payment' => 'invalid',
    ]);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentOrderId($order->order_id);
    $orderManager->setCurrentPaymentCode('invalid');
    LocationFacade::updateOrderType($order->order_type);

    Livewire::test(Checkout::class)
        ->dispatch('checkout::validate')
        ->assertHasErrors(['fields.payment' => [lang('igniter.cart::default.checkout.error_invalid_payment')]]);
});

it('onValidate shows the invalid payment error on the payment field and keeps it after the next request', function(): void {
    setupCheckout();
    $order = Order::factory()->create([
        'order_type' => Location::COLLECTION,
        'payment' => 'invalid',
    ]);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentOrderId($order->order_id);
    $orderManager->setCurrentPaymentCode('invalid');
    LocationFacade::updateOrderType($order->order_type);

    // The payment field renders the error stored under `fields.payment`, so a
    // bare `payment` key is never shown. Livewire also only carries error keys
    // that map to a component property into the next request.
    Livewire::test(Checkout::class)
        ->dispatch('checkout::validate')
        ->assertSee(lang('igniter.cart::default.checkout.error_invalid_payment'))
        ->set('fields.first_name', 'John')
        ->assertSee(lang('igniter.cart::default.checkout.error_invalid_payment'))
        ->assertHasErrors(['fields.payment' => [lang('igniter.cart::default.checkout.error_invalid_payment')]]);
});

it('onValidate fails validation when delivery address is invalid', function(): void {
    setting()->set(['location_order' => '1']);
    setupCheckout();

    Geocoder::shouldReceive('geocode')->andReturn(collect([
        GeoliteLocation::createFromArray([
            'latitude' => 51.50987615,
            'longitude' => -0.1446716,
            'subLocality' => 'Suburb',
            'locality' => 'City',
            'postalCode' => '12345',
        ]),
    ]));

    Livewire::test(Checkout::class)
        ->dispatch('checkout::validate');

    expect(flash()->messages()->first())->message->toBe(lang('igniter.local::default.alert_no_search_query'));
});

it('onValidate adds a delivery address error when delivery address validation fails', function(): void {
    setting()->set(['location_order' => '1']);
    $result = setupCheckout();

    $area = LocationArea::factory()->create([
        'type' => 'polygon',
        'conditions' => [
            ['type' => 'above', 'amount' => 5, 'total' => 0, 'priority' => 1],
        ],
        'boundaries' => [
            'vertices' => '[{"lat":51.525998393642936,"lng":-0.13086516710191232},{"lat":51.506999160557775,"lng":-0.13052184434800607},{"lat":51.50651835413632,"lng":-0.17409930227410442},{"lat":51.526225344669776,"lng":-0.17351994512688762}]',
        ],
    ]);
    $result->location->delivery_areas()->save($area);
    LocationFacade::updateNearbyArea($area);

    $order = resolve(OrderManager::class)->getOrder();
    $order->order_type = Location::DELIVERY;
    $order->save();
    LocationFacade::updateOrderType(Location::DELIVERY);

    Geocoder::shouldReceive('geocode')->andReturn(collect([
        GeoliteLocation::createFromArray([
            'latitude' => 51.50987615,
            'longitude' => -0.1446716,
            'subLocality' => 'Suburb',
            'locality' => 'City',
            'postalCode' => '12345',
        ]),
    ]));

    Livewire::test(Checkout::class)
        ->dispatch('checkout::validate')
        ->assertHasErrors(['delivery_address' => [lang('igniter.local::default.alert_missing_street_address')]]);
});

it('onValidate requires a delivery address when the delivery area restriction is disabled', function(): void {
    setting()->set(['location_order' => '0']);
    setupCheckout();

    // No usable position, so no address is prepared onto the order
    LocationFacade::updateUserPosition(new GeoliteLocation('test'));

    $order = resolve(OrderManager::class)->getOrder();
    $order->order_type = Location::DELIVERY;
    $order->save();
    LocationFacade::updateOrderType(Location::DELIVERY);

    Livewire::test(Checkout::class)
        ->dispatch('checkout::validate')
        ->assertHasErrors(['delivery_address' => [lang('igniter.local::default.alert_missing_street_address')]]);
});

it('onValidate does not geocode the delivery address when the delivery area restriction is disabled', function(): void {
    setting()->set(['location_order' => '0']);
    setupCheckout();

    $order = resolve(OrderManager::class)->getOrder();
    $order->order_type = Location::DELIVERY;
    $order->save();
    LocationFacade::updateOrderType(Location::DELIVERY);

    Geocoder::shouldReceive('geocode')->never();

    Livewire::test(Checkout::class)
        ->dispatch('checkout::validate')
        ->assertHasNoErrors('delivery_address');
});

it('onValidate dispatches an event on success', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $order = Order::factory()->create([
        'order_type' => Location::COLLECTION,
    ]);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentOrderId($order->order_id);
    LocationFacade::updateOrderType($order->order_type);

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->dispatch('checkout::validate')
        ->assertDispatched('checkout::validated');

    Event::assertDispatched('igniter.orange.validateCheckout');
});

it('onConfirm fails validation when checkout security fails', function(): void {
    Event::fake(['igniter.orange.checkCheckoutSecurity']);
    $result = setupCheckout();

    $component = Livewire::test(Checkout::class);

    $area = LocationArea::factory()->create([
        'conditions' => [
            ['type' => 'above', 'amount' => -1, 'total' => 0, 'priority' => 1],
        ],
    ]);
    $result->location->delivery_areas()->save($area);
    LocationFacade::updateNearbyArea($area);

    $component->dispatch('checkout::confirm')
        ->assertRedirect(restaurant_url('local.menus'));

    // The reason is kept for the menu page the customer is sent to
    expect(flash()->messages()->first())->level->toBe('warning')
        ->message->toBe(lang('igniter.local::default.alert_delivery_area_unavailable'));
});

it('onConfirm redirects to success page when order is already processed', function(): void {
    Event::fake([
        'igniter.orange.checkCheckoutSecurity',
        'admin.order.paymentProcessed',
        'admin.statusHistory.added',
    ]);
    setupCheckout();
    $component = Livewire::test(Checkout::class);

    $order = resolve(OrderManager::class)->getOrder();
    $order->markAsPaymentProcessed();
    $order->updateOrderStatus(1);

    $component->dispatch('checkout::confirm')
        ->assertRedirect(page_url('checkout.success', ['hash' => $order->hash]));
});

it('onConfirm redirects to payment when in two page checkout mode', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $order = Order::factory()->create([
        'order_type' => Location::COLLECTION,
    ]);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentOrderId($order->order_id);
    LocationFacade::updateOrderType($order->order_type);

    Livewire::test(Checkout::class, ['isTwoPageCheckout' => true, 'agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
        ->set('checkoutStep', 'details')
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->dispatch('checkout::confirm')
        ->assertRedirectContains('?step=pay');

    Event::assertDispatched('igniter.orange.validateCheckout');
});

it('onConfirm errors when order total is below payment minimum order total', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $order = Order::factory()->create([
        'order_type' => Location::COLLECTION,
    ]);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentOrderId($order->order_id);
    LocationFacade::updateOrderType($order->order_type);
    $payment = Payment::firstWhere('code', 'cod');
    $payment->order_total = 100;
    $payment->save();

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->dispatch('checkout::confirm')
        ->assertHasErrors(['fields.payment' => [sprintf(
            lang('igniter.payregister::default.alert_min_order_total'),
            currency_format(100.00),
            'Cash On Delivery',
        )]]);
});

it('onConfirm does not redirect when payment gateway returns false', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $order = Order::factory()->create([
        'order_type' => Location::COLLECTION,
    ]);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentOrderId($order->order_id);
    LocationFacade::updateOrderType($order->order_type);
    $payment = Payment::firstWhere('code', 'cod');
    $payment->class_name = TestPaymentWithFalse::class;
    $payment->save();

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->dispatch('checkout::confirm')
        ->assertNoRedirect();
});

it('onConfirm ignores submitted fields the checkout form does not define', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $order = Order::factory()->create([
        'customer_id' => null,
        'order_type' => Location::COLLECTION,
        'processed' => 0,
        'status_id' => 0,
        'assignee_id' => null,
    ]);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentOrderId($order->order_id);
    LocationFacade::updateOrderType($order->order_type);
    $payment = Payment::firstWhere('code', 'cod');
    $payment->class_name = TestPaymentWithFalse::class;
    $payment->save();

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->set('fields.payment', 'cod')
        ->set('fields.processed', 1)
        ->set('fields.status_id', 1)
        ->set('fields.assignee_id', 1)
        ->dispatch('checkout::confirm');

    $order->refresh();
    expect($order->first_name)->toBe('John')
        ->and($order->isPaymentProcessed())->toBeFalse()
        ->and((int)$order->status_id)->toBe(0)
        ->and($order->assignee_id)->toBeNull();
});

it('onConfirm keeps payment fields out of the saved order but passes them to the gateway', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $order = Order::factory()->create([
        'customer_id' => null,
        'order_type' => Location::COLLECTION,
        'processed' => 0,
        'status_id' => 0,
        'assignee_id' => null,
        'invoice_prefix' => null,
        'invoice_date' => null,
        'comment' => null,
    ]);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentOrderId($order->order_id);
    LocationFacade::updateOrderType($order->order_type);
    $payment = Payment::firstWhere('code', 'cod');
    $payment->class_name = TestPaymentCapturesData::class;
    $payment->save();
    TestPaymentCapturesData::$captured = null;

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideDeliveryCommentField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->set('fields.comment', 'Real comment')
        ->set('fields.payment', 'cod')
        ->set('fields.payment_fields', [
            'gateway_token' => 'tok_123',
            'comment' => 'Injected comment',
            'invoice_prefix' => '<script>alert(1)</script>',
            'invoice_date' => '2020-01-01 00:00:00',
            'processed' => 1,
            'status_id' => 1,
            'assignee_id' => 1,
            'delivery_comment' => 'Injected delivery comment',
        ])
        ->dispatch('checkout::confirm');

    $order->refresh();
    expect($order->first_name)->toBe('John')
        ->and($order->comment)->toBe('Real comment')
        ->and($order->delivery_comment)->toBeNull()
        ->and($order->invoice_prefix)->toBeNull()
        ->and($order->invoice_date)->toBeNull()
        ->and($order->isPaymentProcessed())->toBeFalse()
        ->and((int)$order->status_id)->toBe(0)
        ->and($order->assignee_id)->toBeNull()
        ->and(TestPaymentCapturesData::$captured)->toBeArray()
        ->and(TestPaymentCapturesData::$captured['gateway_token'])->toBe('tok_123')
        ->and(TestPaymentCapturesData::$captured['comment'])->toBe('Real comment');
});

it('onConfirm redirects when payment gateway redirects', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $order = Order::factory()->create([
        'order_type' => Location::COLLECTION,
    ]);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentOrderId($order->order_id);
    LocationFacade::updateOrderType($order->order_type);
    $payment = Payment::firstWhere('code', 'cod');
    $payment->class_name = TestPaymentReturnsRedirect::class;
    $payment->save();

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->set('fields.payment', 'cod')
        ->dispatch('checkout::confirm')
        ->assertRedirect('http://example.com');
});

it('onConfirm requires the terms to be agreed when the terms field is missing from the submitted fields', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $orderManager = resolve(OrderManager::class);
    $order = $orderManager->getOrder();
    $order->order_type = Location::COLLECTION;
    $order->save();
    LocationFacade::updateOrderType(Location::COLLECTION);

    // A Livewire update may replace the whole public `fields` array, so a
    // crafted or desynced request can omit the termsAgreed key entirely.
    Livewire::test(Checkout::class, ['hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
        ->set('fields', [
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'test@example.com',
            'payment' => 'cod',
        ])
        ->dispatch('checkout::confirm')
        ->assertHasErrors(['fields.termsAgreed'])
        ->assertNoRedirect();

    expect($order->fresh()->isPaymentProcessed())->toBeFalse();
});

it('does not let the browser change the checkout settings', function(string $property, mixed $value): void {
    setupCheckout();

    Livewire::test(Checkout::class)->set($property, $value);
})->with([
    'terms page' => ['agreeTermsSlug', ''],
    'two page checkout' => ['isTwoPageCheckout', true],
    'hide telephone' => ['hideTelephoneField', true],
    'telephone required' => ['telephoneIsRequired', false],
    'hide comment' => ['hideCommentField', true],
    'hide delivery comment' => ['hideDeliveryCommentField', true],
    'success page' => ['successPage', 'https://evil.test'],
    'checkout page' => ['checkoutPage', 'https://evil.test'],
    'menus page' => ['menusPage', 'https://evil.test'],
])->throws(CannotUpdateLockedPropertyException::class);

it('onConfirm redirects to success page when the terms are agreed', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $orderManager = resolve(OrderManager::class);
    $order = $orderManager->getOrder();
    $order->order_type = Location::COLLECTION;
    $order->save();
    LocationFacade::updateOrderType(Location::COLLECTION);

    Livewire::test(Checkout::class, ['hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->set('fields.payment', 'cod')
        ->set('fields.termsAgreed', '1')
        ->dispatch('checkout::confirm')
        ->assertHasNoErrors()
        ->assertRedirect(page_url('checkout.success', ['hash' => $order->hash]));
});

it('onConfirm redirects to success page correctly', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $orderManager = resolve(OrderManager::class);
    $order = $orderManager->getOrder();
    $order->order_type = Location::COLLECTION;
    $order->save();
    LocationFacade::updateOrderType(Location::COLLECTION);

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->set('fields.payment', 'cod')
        ->dispatch('checkout::confirm')
        ->assertRedirect(page_url('checkout.success', ['hash' => $order->hash]));
});

it('onConfirm locks the time slot for its own location only', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    $this->freezeTime();

    $lockKeys = [];
    $this->mock(EnsureUniqueProcess::class)
        ->shouldReceive('attemptWithLock')
        ->andReturnUsing(function(string $lockKey) use (&$lockKeys): void {
            $lockKeys[] = $lockKey;
        });

    $slots = [];
    foreach (range(1, 2) as $ignored) {
        setupCheckout();
        LocationFacade::updateOrderType(Location::COLLECTION);
        $order = resolve(OrderManager::class)->getOrder();
        $slots[] = $order->order_date.$order->order_time.$order->order_type;

        Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideCommentField' => true, 'hideDeliveryCommentField' => true])
            ->set('fields.first_name', 'John')
            ->set('fields.last_name', 'Doe')
            ->set('fields.email', 'test@example.com')
            ->set('fields.payment', 'cod')
            ->dispatch('checkout::confirm');

        resolve(OrderManager::class)->clearOrder();
    }

    expect($slots[0])->toBe($slots[1])
        ->and($lockKeys)->toHaveCount(2)
        ->and($lockKeys[0])->not->toBe($lockKeys[1])
        ->and(strlen($lockKeys[0]))->toBeLessThanOrEqual(64);
});

it('updates selected payment correctly', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentPaymentCode('stripe');

    Livewire::test(Checkout::class)
        ->set('fields.payment', '')
        ->dispatch('checkout::choose-payment', code: 'cod')
        ->assertSet('fields.payment', 'cod');
});

it('deletes customer payment profile correctly', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $customer = Customer::factory()->create();
    $payment = Payment::firstWhere('code', 'cod');
    $payment->class_name = TestPaymentWithProfile::class;
    $payment->save();
    PaymentProfile::create([
        'customer_id' => $customer->getKey(),
        'payment_id' => $payment->getKey(),
    ]);

    Livewire::actingAs($customer, 'igniter-customer')
        ->test(Checkout::class)
        ->dispatch('checkout::delete-payment-profile', code: 'cod');

    expect(PaymentProfile::where('customer_id', $customer->getKey())->count())->toBe(0);
});

class TestPaymentWithFalse extends BasePaymentGateway
{
    public static ?string $paymentFormView = 'igniter.payregister::_partials.cod.payment_form';

    #[Override]
    public function defineFieldsConfig(): string
    {
        return 'igniter.payregister::/models/cod';
    }

    #[Override]
    public function processPaymentForm($data, $host, $order): bool
    {
        return false;
    }
}

class TestPaymentReturnsRedirect extends BasePaymentGateway
{
    public static ?string $paymentFormView = 'igniter.payregister::_partials.cod.payment_form';

    #[Override]
    public function defineFieldsConfig(): string
    {
        return 'igniter.payregister::/models/cod';
    }

    #[Override]
    public function processPaymentForm($data, $host, $order): Redirector
    {
        return redirect('http://example.com');
    }
}

class TestPaymentWithProfile extends Cod
{
    use WithPaymentProfile;

    #[Override]
    public function paymentProfileExists(Customer $customer): ?bool
    {
        return true;
    }

    #[Override]
    public function deletePaymentProfile(Customer $customer, PaymentProfile $profile) {}
}

class TestPaymentCapturesData extends BasePaymentGateway
{
    public static ?array $captured = null;

    public static ?string $paymentFormView = 'igniter.payregister::_partials.cod.payment_form';

    #[Override]
    public function defineFieldsConfig(): string
    {
        return 'igniter.payregister::/models/cod';
    }

    #[Override]
    public function processPaymentForm($data, $host, $order): bool
    {
        static::$captured = $data;

        return false;
    }
}

it('shows the order comment but not the driver note on a pickup order', function(): void {
    setupCheckout();
    LocationFacade::updateOrderType(Location::COLLECTION);

    Livewire::test(Checkout::class)
        ->assertSet('fields', fn($fields): bool => array_key_exists('comment', $fields)
            && !array_key_exists('delivery_comment', $fields))
        ->assertSeeHtml('wire:model="fields.comment"')
        ->assertDontSeeHtml('wire:model="fields.delivery_comment"');
});

it('shows the order comment and the driver note on a delivery order', function(): void {
    setupCheckout();
    LocationFacade::updateOrderType(Location::DELIVERY);

    Livewire::test(Checkout::class)
        ->assertSet('fields', fn($fields): bool => array_key_exists('comment', $fields)
            && array_key_exists('delivery_comment', $fields))
        ->assertSeeHtml('wire:model="fields.comment"')
        ->assertSeeHtml('wire:model="fields.delivery_comment"');
});

it('onConfirm clears a driver note saved before the order was changed to pickup', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $orderManager = resolve(OrderManager::class);
    $order = $orderManager->getOrder();
    $order->order_type = Location::COLLECTION;
    $order->delivery_comment = 'Ring the bell twice';
    $order->save();
    LocationFacade::updateOrderType(Location::COLLECTION);

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->set('fields.comment', 'Extra napkins')
        ->set('fields.payment', 'cod')
        ->dispatch('checkout::confirm')
        ->assertHasNoErrors();

    $order->refresh();
    expect($order->comment)->toBe('Extra napkins')
        ->and($order->delivery_comment)->toBeNull();
});

it('onConfirm does not save a driver note submitted for a pickup order', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $orderManager = resolve(OrderManager::class);
    $order = $orderManager->getOrder();
    $order->order_type = Location::COLLECTION;
    $order->save();
    LocationFacade::updateOrderType(Location::COLLECTION);

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->set('fields.delivery_comment', 'Leave it at the door')
        ->set('fields.payment', 'cod')
        ->dispatch('checkout::confirm')
        ->assertHasNoErrors();

    expect($order->refresh()->delivery_comment)->toBeNull();
});

it('onConfirm does not save a value submitted for a hidden field', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    $orderManager = resolve(OrderManager::class);
    $order = $orderManager->getOrder();
    $order->order_type = Location::COLLECTION;
    $order->comment = null;
    $order->save();
    LocationFacade::updateOrderType(Location::COLLECTION);

    Livewire::test(Checkout::class, ['agreeTermsSlug' => '', 'hideTelephoneField' => true, 'hideCommentField' => true])
        ->set('fields.first_name', 'John')
        ->set('fields.last_name', 'Doe')
        ->set('fields.email', 'test@example.com')
        ->set('fields.comment', 'Injected comment')
        ->set('fields.payment', 'cod')
        ->dispatch('checkout::confirm')
        ->assertHasNoErrors();

    expect($order->refresh()->comment)->toBeNull();
});

it('saves the order items with the total when choosing a payment method', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    $checkout = setupCheckout();
    LocationFacade::updateOrderType(Location::COLLECTION);
    Cart::update($checkout->cartItem->rowId, 20);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentPaymentCode('stripe');
    $order = $orderManager->saveOrder($orderManager->getOrder(), ['payment' => 'stripe']);
    $orderManager->setCurrentOrderId($order->getKey());
    expect((float)$order->fresh()->order_total)->toBe(200.0);

    Cart::update($checkout->cartItem->rowId, 1);
    Livewire::test(Checkout::class)->dispatch('checkout::choose-payment', code: 'cod');

    expect($order->fresh())
        ->payment->toBe('cod')
        ->and((float)$order->fresh()->order_total)->toBe(10.0)
        ->and((int)$order->menus()->sum('quantity'))->toBe(1)
        ->and((float)$order->totals()->firstWhere('code', 'total')->value)->toBe(10.0);
});

it('does not change the payment method of a paid order', function(): void {
    Event::fake(['igniter.orange.validateCheckout']);
    setupCheckout();
    LocationFacade::updateOrderType(Location::COLLECTION);
    $orderManager = resolve(OrderManager::class);
    $orderManager->setCurrentPaymentCode('stripe');
    $order = $orderManager->saveOrder($orderManager->getOrder(), ['payment' => 'stripe']);
    $orderManager->setCurrentOrderId($order->getKey());

    $component = Livewire::test(Checkout::class);
    Order::whereKey($order->getKey())->update(['processed' => 1, 'status_id' => 1]);
    $component->dispatch('checkout::choose-payment', code: 'cod')->assertRedirect();

    expect($order->fresh()->payment)->toBe('stripe');
});

it('keeps an order that is paid while a payment method is chosen', function(): void {
    setupCheckout();
    $order = Order::factory()->create(['payment' => 'stripe', 'order_total' => 200, 'processed' => 0]);
    Order::whereKey($order->getKey())->update(['processed' => 1]);

    (fn() => $this->saveOrderPayment($order, 'cod'))->call(new Checkout);

    expect($order->fresh())
        ->payment->toBe('stripe')
        ->and((float)$order->fresh()->order_total)->toBe(200.0);
});
