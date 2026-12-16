<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Http\Controllers;

use Igniter\Main\Http\Middleware\CheckInitialSetup;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Customer;

it('logs out the user', function(): void {
    $customer = Customer::factory()->create();

    $this
        ->withoutMiddleware(CheckInitialSetup::class)
        ->actingAs($customer)
        ->get(route('igniter.theme.account.logout'));

    expect(Auth::check())->toBeFalse();
});

it('sends the user home instead of back to a combined asset', function(): void {
    $customer = Customer::factory()->create();

    $this
        ->withoutMiddleware(CheckInitialSetup::class)
        ->actingAs($customer)
        ->withHeaders(['referer' => url('/_assets/app.css?v=123')])
        ->get(route('igniter.theme.account.logout'))
        ->assertRedirect(page_url('home'));
});
