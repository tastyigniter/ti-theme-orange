<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire;

use Igniter\Cart\Models\Order;
use Igniter\Local\Models\Review;
use Igniter\Local\Models\ReviewSettings;
use Igniter\Orange\Livewire\LeaveReview;
use Igniter\Reservation\Models\Reservation;
use Igniter\User\Models\Customer;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

it('returns correct component meta', function(): void {
    $meta = LeaveReview::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::leave-review')
        ->and($meta['name'])->toBe('igniter.orange::default.component_leave_review_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_leave_review_desc');
});

it('defines properties correctly', function(): void {
    $component = new LeaveReview;
    $properties = $component->defineProperties();

    expect(array_keys($properties))->toContain('type');
});

it('mounts and prepare props', function(): void {
    Livewire::test(LeaveReview::class)
        ->assertSet('type', 'order')
        ->assertSet('hashParamName', 'hash')
        ->assertSet('reviewableHash', null)
        ->assertSet('comment', null)
        ->assertSet('delivery', 0)
        ->assertSet('quality', 0)
        ->assertSet('service', 0);
});

it('errors when leaving a review for an incomplete order', function(): void {
    $customer = Customer::factory()->create();
    $order = Order::factory()->create([
        'customer_id' => $customer->getKey(),
        'processed' => '1',
    ]);
    Livewire::actingAs($customer, 'igniter-customer')
        ->test(LeaveReview::class, ['reviewableHash' => $order->hash])
        ->set('delivery', 5)
        ->set('quality', 5)
        ->set('service', 5)
        ->set('comment', 'Great service!')
        ->call('onLeaveReview')
        ->assertHasErrors(['comment']);
});

it('leaves review for order', function(): void {
    $customer = Customer::factory()->create();
    $order = Order::factory()->create([
        'customer_id' => $customer->getKey(),
        'processed' => '1',
    ]);
    $order->status_history()->create([
        'status_id' => setting('completed_order_status')[0],
        'comment' => 'Order completed',
    ]);

    Livewire::actingAs($customer, 'igniter-customer')
        ->test(LeaveReview::class, ['reviewableHash' => $order->hash])
        ->set('delivery', 5)
        ->set('quality', 5)
        ->set('service', 5)
        ->set('comment', 'Great service!')
        ->call('onLeaveReview');

    expect(Review::firstWhere([
        'reviewable_type' => 'orders',
        'review_text' => 'Great service!',
        'delivery' => 5,
        'quality' => 5,
        'service' => 5,
    ]))->not->toBeNull();
});

it('leaves review for reservation', function(): void {
    $customer = Customer::factory()->create();
    $reservation = Reservation::factory()->create([
        'customer_id' => $customer->getKey(),
    ]);
    $reservation->status_history()->create([
        'status_id' => setting('confirmed_reservation_status'),
        'comment' => 'Reservation completed',
    ]);

    Livewire::actingAs($customer, 'igniter-customer')
        ->test(LeaveReview::class, ['reviewableHash' => $reservation->hash, 'type' => 'reservation'])
        ->set('delivery', 5)
        ->set('quality', 5)
        ->set('service', 5)
        ->set('comment', 'Great service!')
        ->call('onLeaveReview');

    expect(Review::firstWhere([
        'reviewable_type' => 'reservations',
        'review_text' => 'Great service!',
        'delivery' => 5,
        'quality' => 5,
        'service' => 5,
    ]))->not->toBeNull();
});

it('rejects ratings outside the star range', function(string $field, int $score): void {
    $customer = Customer::factory()->create();
    $order = Order::factory()->create([
        'customer_id' => $customer->getKey(),
        'processed' => '1',
    ]);
    $order->status_history()->create([
        'status_id' => setting('completed_order_status')[0],
        'comment' => 'Order completed',
    ]);

    Livewire::actingAs($customer, 'igniter-customer')
        ->test(LeaveReview::class, ['reviewableHash' => $order->hash])
        ->set('delivery', 5)
        ->set('quality', 5)
        ->set('service', 5)
        ->set($field, $score)
        ->set('comment', 'Great service!')
        ->call('onLeaveReview')
        ->assertHasErrors($field);

    expect(Review::query()->where('reviewable_id', $order->getKey())->exists())->toBeFalse();
})->with([
    'quality above the hints' => ['quality', 999],
    'delivery above the hints' => ['delivery', 6],
    'service of zero' => ['service', 0],
]);

it('does not let the browser change the review target settings', function(string $property, string $value): void {
    Livewire::test(LeaveReview::class)->set($property, $value);
})->with([
    'type' => ['type', 'reservation'],
    'hash param' => ['hashParamName', 'code'],
    'hash' => ['reviewableHash', 'abc'],
])->throws(CannotUpdateLockedPropertyException::class);

it('shows each saved rating on its own stars', function(): void {
    $customer = Customer::factory()->create();
    $order = Order::factory()->create([
        'customer_id' => $customer->getKey(),
        'processed' => '1',
    ]);
    $order->status_history()->create([
        'status_id' => setting('completed_order_status')[0],
        'comment' => 'Order completed',
    ]);
    Review::create([
        'customer_id' => $customer->getKey(),
        'location_id' => $order->location_id,
        'reviewable_type' => 'orders',
        'reviewable_id' => $order->getKey(),
        'author' => 'Test',
        'quality' => 5,
        'delivery' => 3,
        'service' => 1,
        'review_text' => 'Saved review',
    ]);

    $html = Livewire::actingAs($customer, 'igniter-customer')
        ->test(LeaveReview::class, ['reviewableHash' => $order->hash])
        ->html();

    $filled = collect(explode('form-group flex-fill', $html))->slice(1)
        ->map(fn(string $group): int => substr_count($group, 'class="fa-star fa"'))
        ->values()->all();

    expect($filled)->toBe([5, 3, 1]);
});

it('tells the customer when reviews were switched off while the form was open', function(): void {
    $customer = Customer::factory()->create();
    $order = Order::factory()->create([
        'customer_id' => $customer->getKey(),
        'processed' => '1',
    ]);
    $order->status_history()->create([
        'status_id' => setting('completed_order_status')[0],
        'comment' => 'Order completed',
    ]);

    $component = Livewire::actingAs($customer, 'igniter-customer')
        ->test(LeaveReview::class, ['reviewableHash' => $order->hash])
        ->set('delivery', 5)
        ->set('quality', 5)
        ->set('service', 5)
        ->set('comment', 'Great service!');

    // An earlier test bound the model's save and fetch hooks to its own event dispatcher: bind them again
    ReviewSettings::flushEventListeners();
    ReviewSettings::clearInternalCache();
    ReviewSettings::set('allow_reviews', false);
    ReviewSettings::clearInternalCache();

    $component->call('onLeaveReview')->assertHasNoErrors();

    expect(flash()->messages()->first())->level->toBe('warning')
        ->message->toBe(lang('igniter.local::default.review.alert_review_disabled'))
        ->and(Review::where('review_text', 'Great service!')->exists())->toBeFalse();
});
