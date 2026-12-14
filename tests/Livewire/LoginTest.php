<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire;

use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Livewire\Login;
use Igniter\System\Mail\AnonymousTemplateMailable;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Customer;
use Igniter\User\Models\CustomerGroup;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

it('initialize component correctly', function(): void {
    $component = new Login;

    expect(class_uses_recursive($component))
        ->toContain(ConfigurableComponent::class, UsesPage::class)
        ->and($component->registrationAllowed)->toBeTrue()
        ->and($component->redirectPage)->toBe('account.account');
});

it('returns correct component meta', function(): void {
    $meta = Login::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::login')
        ->and($meta['name'])->toBe('igniter.orange::default.component_login_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_login_desc');
});

it('defines properties correctly', function(): void {
    $component = new Login;
    $properties = $component->defineProperties();

    expect(array_keys($properties))->toContain('redirectPage', 'activationPage');
});

it('mounts and prepare props', function(): void {
    Livewire::test(Login::class)
        ->assertSet('registrationAllowed', true)
        ->assertSet('redirectPage', 'account.account');
});

it('does not set an intended redirect url when one is already set', function(): void {
    redirect()->setIntendedUrl(page_url('account/orders'));

    Livewire::test(Login::class);

    expect(redirect()->getIntendedUrl())->toBe(page_url('account/orders'));
});

it('does not set an intended redirect url when previous url is external', function(): void {
    Livewire::withHeaders(['referer' => 'https://google.com'])
        ->test(Login::class);

    expect(redirect()->getIntendedUrl())->toBeNull();
});

it('returns current authenticated customer', function(): void {
    $customer = Customer::factory()->create();

    Livewire::test(Login::class)
        ->call('customer')
        ->assertReturned(null);

    Livewire::actingAs($customer, 'igniter-customer')
        ->test(Login::class)
        ->call('customer')
        ->assertReturned(fn($value): bool => $value['customer_id'] === $customer->getKey());
});

it('logs in user', function(): void {
    $customer = Customer::factory()->create();

    Livewire::test(Login::class)
        ->set('form.email', $customer->email)
        ->set('form.password', 'password')
        ->set('form.remember', true)
        ->call('onLogin')
        ->assertRedirect();
});

it('logs in user and redirects to custom url', function(): void {
    $customer = Customer::factory()->create();

    Livewire::withQueryParams(['redirect' => 'account.orders'])
        ->test(Login::class)
        ->set('form.email', $customer->email)
        ->set('form.password', 'password')
        ->set('form.remember', true)
        ->call('onLogin')
        ->assertRedirect(page_url('account.orders'));
});

it('logs in user and follows a redirect that stays on this site', function(string $target): void {
    $customer = Customer::factory()->create();

    Livewire::withQueryParams(['redirect' => $target])
        ->test(Login::class)
        ->set('form.email', $customer->email)
        ->set('form.password', 'password')
        ->call('onLogin')
        ->assertRedirect(str_starts_with($target, '/') ? url($target) : $target);
})->with([
    'relative path' => ['/account/order/5?hash=abc'],
    'absolute url on this site' => fn(): string => url('/menus'),
]);

it('logs in user and ignores a redirect that leaves this site', function(string $redirect, bool $intendedRedirect): void {
    $customer = Customer::factory()->create();
    redirect()->setIntendedUrl(url('/menus'));

    Livewire::withQueryParams(['redirect' => $redirect])
        ->test(Login::class, ['intendedRedirect' => $intendedRedirect, 'redirectPage' => 'account.orders'])
        ->set('form.email', $customer->email)
        ->set('form.password', 'password')
        ->call('onLogin')
        ->assertRedirect($intendedRedirect ? url('/menus') : page_url('account.orders'));
})->with([
    'external url' => ['https://evil.test/login'],
    'protocol relative url' => ['//evil.test/login'],
    'backslash trick' => ['/\\evil.test'],
])->with([
    'intended redirect' => [true],
    'configured redirect page' => [false],
]);

it('does not set an intended redirect url when previous url only starts with this site url', function(string $suffix): void {
    Livewire::withHeaders(['referer' => rtrim(url('/'), '/').$suffix])
        ->test(Login::class);

    expect(redirect()->getIntendedUrl())->toBeNull();
})->with([
    'longer host' => ['.evil.test/login'],
    'credentials before another host' => ['@evil.test/login'],
]);

it('does not set an intended redirect url when previous url is a combined asset', function(): void {
    Livewire::withHeaders(['referer' => url('/_assets/app.css?v=123')])
        ->test(Login::class);

    expect(redirect()->getIntendedUrl())->toBeNull();
});

it('sets an intended redirect url when previous url is on this site', function(): void {
    Livewire::withHeaders(['referer' => url('/menus')])
        ->test(Login::class);

    expect(redirect()->getIntendedUrl())->toBe(url('/menus'));
});

it('logs in user and redirects to configured redirect page', function(): void {
    $customer = Customer::factory()->create();

    Livewire::test(Login::class, ['intendedRedirect' => false, 'redirectPage' => 'account.orders'])
        ->set('form.email', $customer->email)
        ->set('form.password', 'password')
        ->set('form.remember', true)
        ->call('onLogin')
        ->assertRedirect(page_url('account.orders'));
});

it('fails to log in user with invalid credentials', function(): void {
    Livewire::test(Login::class)
        ->set('form.email', 'test@email.com')
        ->set('form.password', 'password')
        ->call('onLogin')
        ->assertHasErrors(['form.email']);
});

it('fails to log in user with invalid email', function(): void {
    Livewire::test(Login::class)
        ->set('form.email', 'testemail.com')
        ->set('form.password', 'password')
        ->call('onLogin')
        ->assertHasErrors(['form.email']);
});

it('fails to log in user with invalid password', function(): void {
    $customer = Customer::factory()->create();

    Livewire::test(Login::class)
        ->set('form.email', $customer->email)
        ->set('form.password', 'pass')
        ->call('onLogin')
        ->assertHasErrors(['form.password']);
});

it('fails to log in user with empty email', function(): void {
    Livewire::test(Login::class)
        ->set('form.email', '')
        ->set('form.password', 'password')
        ->call('onLogin')
        ->assertHasErrors(['form.email']);
});

it('refuses to log in a customer whose email address is not verified and offers a resend', function(): void {
    $customer = Customer::factory()->create(['email_verified_at' => null, 'is_activated' => true, 'status' => true]);

    Livewire::test(Login::class)
        ->set('form.email', $customer->email)
        ->set('form.password', 'password')
        ->call('onLogin')
        ->assertHasErrors(['form.email' => lang('igniter.user::default.login.alert_email_not_verified')])
        ->assertSet('showResendVerification', true)
        ->assertSee(lang('igniter.user::default.login.button_resend_verification'));

    expect(Auth::customer())->toBeNull();
});

it('tells a customer awaiting approval that the account is not approved yet', function(): void {
    $group = CustomerGroup::factory()->create(['approval' => true]);
    $customer = Customer::factory()->create([
        'customer_group_id' => $group->getKey(),
        'email_verified_at' => now(),
        'is_activated' => false,
        'status' => true,
    ]);

    Livewire::test(Login::class)
        ->set('form.email', $customer->email)
        ->set('form.password', 'password')
        ->call('onLogin')
        ->assertHasErrors(['form.email' => 'Your account is awaiting approval. You can sign in once the site administrator approves it.'])
        ->assertSet('showResendVerification', false);

    expect(Auth::customer())->toBeNull();
});

it('does not offer a resend after invalid credentials', function(): void {
    Livewire::test(Login::class)
        ->set('form.email', 'unknown@example.com')
        ->set('form.password', 'password')
        ->call('onLogin')
        ->assertHasErrors(['form.email'])
        ->assertSet('showResendVerification', false);
});

it('resends the verification email to an unverified customer', function(): void {
    Mail::fake();
    config(['igniter-auth.timeboxDuration' => 0]);
    $customer = Customer::factory()->create(['email_verified_at' => null, 'status' => true]);
    RateLimiter::clear('igniter.user.verify-email:'.hash('sha256', $customer->email));
    RateLimiter::clear('igniter.user.verify-email-ip:127.0.0.1');

    Livewire::test(Login::class)
        ->set('form.email', $customer->email)
        ->call('onResendVerification')
        ->assertHasNoErrors()
        ->assertSet('showResendVerification', false);

    $code = $customer->fresh()->activation_code;
    expect($code)->not->toBeNull()
        ->and(flash()->messages()->first()->message)->toBe(lang('igniter.user::default.login.alert_verification_sent'));
    Mail::assertQueued(AnonymousTemplateMailable::class, fn($mail): bool => $mail->getTemplateCode() === 'igniter.user::mail.activation'
        && hash('sha256', str((string)$mail->viewData['account_activation_link'])->after('?code=')->toString()) === $code);
});

it('shows the same message when resending to an unknown email address', function(): void {
    Mail::fake();
    config(['igniter-auth.timeboxDuration' => 0]);
    RateLimiter::clear('igniter.user.verify-email:'.hash('sha256', 'unknown@example.com'));
    RateLimiter::clear('igniter.user.verify-email-ip:127.0.0.1');

    Livewire::test(Login::class)
        ->set('form.email', 'unknown@example.com')
        ->call('onResendVerification')
        ->assertHasNoErrors();

    expect(flash()->messages()->first()->message)->toBe(lang('igniter.user::default.login.alert_verification_sent'));
    Mail::assertNothingQueued();
});

it('limits verification email resends', function(): void {
    Mail::fake();
    config(['igniter-auth.timeboxDuration' => 0]);
    RateLimiter::clear('igniter.user.verify-email:'.hash('sha256', 'owner@example.com'));
    RateLimiter::clear('igniter.user.verify-email-ip:127.0.0.1');

    $component = Livewire::test(Login::class)->set('form.email', 'owner@example.com');
    $component->call('onResendVerification')->assertHasNoErrors();
    $component->call('onResendVerification')
        ->assertHasErrors(['form.email' => lang('igniter.user::default.login.alert_verification_throttled')]);
});

it('does not let the browser show the resend button or change the activation page', function(string $property, mixed $value): void {
    Livewire::test(Login::class)->set($property, $value);
})->with([
    'resend button' => ['showResendVerification', true],
    'activation page' => ['activationPage', 'https://evil.test/activate'],
])->throws(CannotUpdateLockedPropertyException::class);
