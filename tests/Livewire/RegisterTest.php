<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire;

use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Livewire\Register;
use Igniter\Reservation\Models\Reservation;
use Igniter\System\Mail\AnonymousTemplateMailable;
use Igniter\User\Actions\RegisterCustomer;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Address;
use Igniter\User\Models\Customer;
use Igniter\User\Models\CustomerGroup;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

it('initialize component correctly', function(): void {
    $component = new Register;

    expect(class_uses_recursive($component))
        ->toContain(ConfigurableComponent::class, UsesPage::class)
        ->and($component->activationCode)->toBe('')
        ->and($component->activationPage)->toBe('account.register')
        ->and($component->agreeTermsSlug)->toBeNull()
        ->and($component->requireRegistrationTerms)->toBeFalse()
        ->and($component->registrationAllowed)->toBeTrue()
        ->and($component->redirectPage)->toBe('account.account')
        ->and($component->loginPage)->toBe('account.login');
});

it('returns correct component meta', function(): void {
    $meta = Register::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::register')
        ->and($meta['name'])->toBe('igniter.orange::default.component_register_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_register_desc');
});

it('defines properties correctly', function(): void {
    $component = new Register;
    $properties = $component->defineProperties();

    expect(array_keys($properties))->toContain(
        'agreeTermsSlug',
        'redirectPage',
        'activationPage',
        'loginPage',
    );
});

it('mounts and prepare props', function(): void {
    setting()->set('allow_registration', false);

    Livewire::test(Register::class)
        ->assertSet('requireRegistrationTerms', false)
        ->assertSet('registrationAllowed', false);
});

it('shows why an unknown activation link failed instead of an error page', function(): void {
    Livewire::test(Register::class, ['activationCode' => 'not-a-real-code'])
        ->assertOk()
        ->assertNoRedirect();

    expect(flash()->messages()->first()?->message)->toBe(lang('igniter.user::default.reset.alert_activation_failed'))
        ->and(Auth::customer())->toBeNull();
});

it('activates previously registered account on mount', function(): void {
    Mail::fake();
    setting()->set(['registration_email' => ['customer', 'admin'], 'site_email' => 'admin@example.com', 'site_name' => 'Site']);

    $customer = Customer::factory()->create([
        'is_activated' => 0,
        'activated_at' => null,
        'status' => false,
        'email_verified_at' => null,
    ]);
    RegisterCustomer::rememberRegistrant($customer);

    Livewire::test(Register::class, ['activationCode' => $customer->generateEmailVerificationCode()]);

    Mail::assertQueued(AnonymousTemplateMailable::class, fn($mail): bool => $mail->getTemplateCode() === 'igniter.user::mail.registration_alert');
    Mail::assertNotQueued(AnonymousTemplateMailable::class, fn($mail): bool => $mail->getTemplateCode() === 'igniter.user::mail.registration');
    expect($customer->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(Auth::customer())->toBeNull()
        ->and(flash()->messages()->first()->message)->toBe(lang('igniter.user::default.login.alert_account_pending_approval'));
});

it('verifies the email address, claims guest orders and logs in an approved customer', function(): void {
    Mail::fake();

    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'owner@example.com',
        'is_activated' => 1,
        'status' => true,
        'email_verified_at' => null,
    ]);
    RegisterCustomer::rememberRegistrant($customer);

    Livewire::test(Register::class, ['activationCode' => $customer->generateEmailVerificationCode()])
        ->assertRedirect(page_url('account.account'));

    expect($customer->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(Auth::customer()?->getKey())->toBe($customer->getKey())
        ->and($order->fresh()->customer_id)->toBe($customer->getKey());
});

it('asks for the account password when the verification link is opened in another browser', function(): void {
    Mail::fake();

    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'owner@example.com',
        'password' => 'owner-password',
        'is_activated' => 1,
        'status' => true,
        'email_verified_at' => null,
    ]);

    $component = Livewire::test(Register::class, ['activationCode' => $customer->generateEmailVerificationCode()])
        ->assertSet('activationRequiresPassword', true)
        ->assertSee(lang('igniter.orange::default.text_verify_email_password'))
        ->assertNoRedirect();

    expect($customer->fresh()->hasVerifiedEmail())->toBeFalse();

    $component->call('onActivate')->assertHasErrors('activationPassword');

    $component->set('activationPassword', 'owner-password')
        ->call('onActivate')
        ->assertRedirect(page_url('account.account'));

    expect($customer->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(Auth::customer()?->getKey())->toBe($customer->getKey())
        ->and($order->fresh()->customer_id)->toBe($customer->getKey());
});

it('does not verify or claim guest orders for an account someone else registered with the email address', function(): void {
    Mail::fake();

    $order = Order::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'victim@example.com',
        'password' => 'attacker-password',
        'is_activated' => 1,
        'status' => true,
        'email_verified_at' => null,
    ]);

    $component = Livewire::test(Register::class, ['activationCode' => $customer->generateEmailVerificationCode()])
        ->assertSet('activationRequiresPassword', true);

    expect(fn() => $component->set('activationPassword', 'guess')->call('onActivate'))
        ->toThrow(ApplicationException::class, lang('igniter.user::default.reset.alert_activation_failed'));

    expect($customer->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and(Auth::customer())->toBeNull()
        ->and($order->fresh()->customer_id)->toBeNull();
});

it('does not let the browser skip the password check', function(): void {
    $customer = Customer::factory()->create(['email_verified_at' => null, 'is_activated' => 1, 'status' => true]);

    Livewire::test(Register::class, ['activationCode' => $customer->generateEmailVerificationCode()])
        ->set('activationRequiresPassword', false);
})->throws(CannotUpdateLockedPropertyException::class);

it('verifies the email address in the browser that registered', function(): void {
    Mail::fake();

    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);

    Livewire::test(Register::class)
        ->set('form.first_name', 'John')
        ->set('form.last_name', 'Doe')
        ->set('form.email', 'owner@example.com')
        ->set('form.password', 'password')
        ->set('form.password_confirmation', 'password')
        ->set('form.telephone', '123456789')
        ->call('onRegister');

    $customer = Customer::whereEmail('owner@example.com')->firstOrFail();
    $customer->approve();

    Livewire::test(Register::class, ['activationCode' => $customer->generateEmailVerificationCode()])
        ->assertSet('activationRequiresPassword', false)
        ->assertRedirect(page_url('account.account'));

    expect($customer->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($order->fresh()->customer_id)->toBe($customer->getKey());
});

it('registers customer', function(): void {
    Mail::fake();

    Livewire::test(Register::class)
        ->set('form.first_name', 'John')
        ->set('form.last_name', 'Doe')
        ->set('form.email', 'test@example.com')
        ->set('form.password', 'password')
        ->set('form.password_confirmation', 'password')
        ->set('form.telephone', '123456789')
        ->set('form.terms', true)
        ->call('onRegister')
        ->assertRedirect(page_url('account.login'));

    Mail::assertQueued(AnonymousTemplateMailable::class, fn($mail): bool => $mail->getTemplateCode() === 'igniter.user::mail.activation');
    Mail::assertNotQueued(AnonymousTemplateMailable::class, fn($mail): bool => $mail->getTemplateCode() === 'igniter.user::mail.registration');

    $customer = Customer::whereEmail('test@example.com')->firstOrFail();
    expect($customer->hasVerifiedEmail())->toBeFalse()
        ->and($customer->activation_code)->not->toBeNull()
        ->and(Auth::customer())->toBeNull();
});

it('does not claim guest orders or log in when registering with their email address', function(bool $requiresApproval): void {
    Mail::fake();

    $customerGroup = CustomerGroup::factory()->create(['approval' => $requiresApproval]);
    $customerGroup->makeDefault();
    CustomerGroup::clearDefaultModel();

    $address = Address::factory()->create(['customer_id' => null]);
    $order = Order::factory()->create([
        'customer_id' => null,
        'email' => 'victim@example.com',
        'address_id' => $address->getKey(),
    ]);
    $reservation = Reservation::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);

    Livewire::test(Register::class)
        ->set('form.first_name', 'Eve')
        ->set('form.last_name', 'Attacker')
        ->set('form.email', 'victim@example.com')
        ->set('form.password', 'password')
        ->set('form.password_confirmation', 'password')
        ->set('form.telephone', '123456789')
        ->call('onRegister')
        ->assertRedirect();

    expect(Auth::customer())->toBeNull()
        ->and($order->fresh()->customer_id)->toBeNull()
        ->and($reservation->fresh()->customer_id)->toBeNull()
        ->and($address->fresh()->customer_id)->toBeNull();
})->with([
    'group without approval' => [false],
    'group with approval' => [true],
]);

it('registers customer and sends email verification', function(): void {
    Mail::fake();

    $customerGroup = CustomerGroup::factory()->create(['approval' => 1]);
    $customerGroup->makeDefault();
    CustomerGroup::clearDefaultModel();

    Livewire::test(Register::class)
        ->set('form.first_name', 'John')
        ->set('form.last_name', 'Doe')
        ->set('form.email', 'test@example.com')
        ->set('form.password', 'password')
        ->set('form.password_confirmation', 'password')
        ->set('form.telephone', '123456789')
        ->set('form.terms', true)
        ->call('onRegister')
        ->assertRedirect();

    Mail::assertQueued(AnonymousTemplateMailable::class, fn($mail): bool => $mail->getTemplateCode() === 'igniter.user::mail.activation');
});

it('follows a sign-up redirect only when it stays on this site', function(string $redirect, ?string $expected): void {
    Mail::fake();

    Livewire::withQueryParams(['redirect' => $redirect])
        ->test(Register::class)
        ->set('form.first_name', 'John')
        ->set('form.last_name', 'Doe')
        ->set('form.email', 'test@example.com')
        ->set('form.password', 'password')
        ->set('form.password_confirmation', 'password')
        ->set('form.telephone', '123456789')
        ->set('form.terms', true)
        ->call('onRegister')
        ->assertRedirect($expected ?? page_url('account.login'));
})->with([
    'page name' => fn(): array => ['account.orders', page_url('account.orders')],
    'relative path' => ['/account/orders', '/account/orders'],
    'absolute url on this site' => fn(): array => [url('/menus'), url('/menus')],
    'other host' => ['https://evil.test/login', null],
    'protocol relative' => ['//evil.test', null],
    'backslash trick' => ['/\\evil.test', null],
    'empty' => ['', null],
]);

it('does not let the browser change its registration settings', function(string $property, mixed $value): void {
    setting()->set('allow_registration', false);

    Livewire::test(Register::class)->set($property, $value);
})->with([
    'registration allowed' => ['registrationAllowed', true],
    'terms required' => ['requireRegistrationTerms', false],
    'terms page' => ['agreeTermsSlug', ''],
    'activation page' => ['activationPage', 'https://evil.test/activate'],
    'login page' => ['loginPage', 'https://evil.test/login'],
    'redirect page' => ['redirectPage', 'https://evil.test'],
])->throws(CannotUpdateLockedPropertyException::class);

it('refuses to register when registration was turned off after the form loaded', function(): void {
    Mail::fake();
    setting()->set('allow_registration', true);

    $component = Livewire::test(Register::class)
        ->assertSet('registrationAllowed', true)
        ->set('form.first_name', 'John')
        ->set('form.last_name', 'Doe')
        ->set('form.email', 'test@example.com')
        ->set('form.password', 'password')
        ->set('form.password_confirmation', 'password')
        ->set('form.telephone', '123456789');

    setting()->set('allow_registration', false);

    expect(fn() => $component->call('onRegister'))->toThrow(ApplicationException::class)
        ->and(Customer::whereEmail('test@example.com')->exists())->toBeFalse()
        ->and(Auth::customer())->toBeNull();
});

it('requires the terms to be accepted when a terms page is set', function(): void {
    Mail::fake();

    Livewire::test(Register::class, ['agreeTermsSlug' => 'terms-and-conditions'])
        ->assertSet('requireRegistrationTerms', true)
        ->set('form.first_name', 'John')
        ->set('form.last_name', 'Doe')
        ->set('form.email', 'test@example.com')
        ->set('form.password', 'password')
        ->set('form.password_confirmation', 'password')
        ->set('form.telephone', '123456789')
        ->call('onRegister')
        ->assertHasErrors('form.terms')
        ->set('form.terms', true)
        ->call('onRegister')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(Customer::whereEmail('test@example.com')->exists())->toBeTrue();
});

it('does not require the terms when no terms page is set', function(): void {
    Mail::fake();

    Livewire::test(Register::class)
        ->set('form.first_name', 'John')
        ->set('form.last_name', 'Doe')
        ->set('form.email', 'test@example.com')
        ->set('form.password', 'password')
        ->set('form.password_confirmation', 'password')
        ->set('form.telephone', '123456789')
        ->call('onRegister')
        ->assertHasNoErrors()
        ->assertRedirect();
});
