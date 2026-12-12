<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire;

use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Livewire\ResetPassword;
use Igniter\System\Mail\AnonymousTemplateMailable;
use Igniter\User\Models\Customer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

it('initialize component correctly', function(): void {
    $component = new ResetPassword;

    expect(class_uses_recursive($component))
        ->toContain(ConfigurableComponent::class, UsesPage::class)
        ->and($component->resetPage)->toBe('account.reset')
        ->and($component->loginPage)->toBe('account.login')
        ->and($component->email)->toBeNull()
        ->and($component->resetCode)->toBeNull()
        ->and($component->password)->toBeNull()
        ->and($component->password_confirmation)->toBeNull()
        ->and($component->message)->toBeNull();
});

it('returns correct component meta', function(): void {
    $meta = ResetPassword::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::reset-password')
        ->and($meta['name'])->toBe('igniter.orange::default.component_reset_password_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_reset_password_desc');
});

it('defines properties correctly', function(): void {
    $component = new ResetPassword;
    $properties = $component->defineProperties();

    expect(array_keys($properties))->toContain(
        'resetPage',
        'loginPage',
    );
});

it('mounts and prepares props', function(): void {
    Livewire::test(ResetPassword::class)
        ->assertSet('resetPage', 'account.reset')
        ->assertSet('loginPage', 'account.login')
        ->assertSet('email', null)
        ->assertSet('resetCode', null)
        ->assertSet('password', null)
        ->assertSet('password_confirmation', null)
        ->assertSet('message', null);
});

it('handles forgot password', function(): void {
    Sleep::fake();
    Mail::fake();

    $customer = Customer::factory()->create([
        'email' => 'test@example.com',
    ]);

    Livewire::test(ResetPassword::class)
        ->set('email', $customer->email)
        ->call('onForgotPassword');

    expect($customer->fresh()->reset_code)->not->toBeNull();

    Mail::assertQueued(AnonymousTemplateMailable::class, fn($mailable): bool => $mailable->getTemplateCode() === 'igniter.user::mail.password_reset_request');

    Sleep::assertSleptTimes(1);
});

it('mails the reset code that the reset link uses', function(): void {
    Sleep::fake();
    Mail::fake();

    $customer = Customer::factory()->create([
        'email' => 'test@example.com',
    ]);

    Livewire::test(ResetPassword::class)
        ->set('email', $customer->email)
        ->call('onForgotPassword');

    $viewData = [];
    Mail::assertQueued(AnonymousTemplateMailable::class, function($mailable) use (&$viewData): bool {
        $viewData = $mailable->viewData;

        return $mailable->getTemplateCode() === 'igniter.user::mail.password_reset_request';
    });

    expect($viewData['reset_code'] ?? null)->toBeString()->not->toBeEmpty()
        ->and($viewData['reset_link'])->toContain($viewData['reset_code'])
        ->and(Customer::whereResetCode($viewData['reset_code'])->first()?->getKey())->toBe($customer->getKey());
});

it('returns the same success when forgot password email is unknown', function(): void {
    Sleep::fake();
    Mail::fake();

    Livewire::test(ResetPassword::class)
        ->set('email', 'unknown@example.com')
        ->call('onForgotPassword')
        ->assertSet('message', lang('igniter.user::default.reset.alert_reset_request_success'))
        ->assertSet('email', null);

    Mail::assertNothingQueued();
    Sleep::assertSleptTimes(1);
});

it('handles reset password', function(): void {
    Mail::fake();

    $customer = Customer::factory()->create([
        'email' => 'test@example.com',
    ]);

    $customer->resetPassword();

    Livewire::test(ResetPassword::class)
        ->set('resetCode', $customer->reset_code)
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('onResetPassword');

    expect(Hash::check('new-password', $customer->fresh()->password))->toBeTrue();

    Mail::assertQueued(AnonymousTemplateMailable::class, fn($mailable): bool => $mailable->getTemplateCode() === 'igniter.user::mail.password_reset');
});

it('throws exception when handles reset password fails', function(): void {
    Mail::fake();

    $customer = Customer::factory()->create([
        'email' => 'test@example.com',
    ]);

    Livewire::test(ResetPassword::class)
        ->set('resetCode', str_random())
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('onResetPassword')
        ->assertHasErrors(['password']);
});

it('does not let the browser change the pages used in the reset emails', function(string $property): void {
    Livewire::test(ResetPassword::class)->set($property, 'https://evil.test/reset');
})->with(['resetPage', 'loginPage'])->throws(CannotUpdateLockedPropertyException::class);
