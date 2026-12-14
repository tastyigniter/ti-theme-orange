<?php

declare(strict_types=1);

use Igniter\Api\Models\Token;
use Igniter\Cart\Facades\Cart;
use Igniter\Cart\Models\Order;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Orange\Livewire\AccountSettings;
use Igniter\System\Mail\AnonymousTemplateMailable;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Customer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function(): void {
    $this->customer = Customer::factory()->create([
        'first_name' => 'Test',
        'last_name' => 'User',
    ]);
});

it('initialize component correctly', function(): void {
    $component = new AccountSettings;

    expect(class_uses_recursive($component))
        ->toContain(ConfigurableComponent::class)
        ->and($component->loginPage)->toBe('account.login');
});

it('returns correct component meta', function(): void {
    $meta = AccountSettings::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::account-settings')
        ->and($meta['name'])->toBe('igniter.orange::default.component_account_settings_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_account_settings_desc');
});

it('defines properties correctly', function(): void {
    $component = new AccountSettings;
    $properties = $component->defineProperties();

    expect($properties['loginPage']['label'])->toBe('Login page')
        ->and($properties['loginPage']['type'])->toBe('select')
        ->and($properties['loginPage']['options'])->toBe([AccountSettings::class, 'getThemePageOptions'])
        ->and($properties['activationPage']['options'])->toBe([AccountSettings::class, 'getThemePageOptions']);
});

it('mounts correctly', function(): void {
    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->assertSet('form.first_name', $this->customer->first_name)
        ->assertSet('form.last_name', $this->customer->last_name)
        ->assertSet('form.telephone', $this->customer->telephone)
        ->assertSet('form.email', $this->customer->email);
});

it('gets cart count correctly', function(): void {
    Cart::shouldReceive('count')->andReturn(5);

    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->call('cartCount')
        ->assertReturned(5);
});

it('gets cart total correctly', function(): void {
    Cart::shouldReceive('total')->andReturn(100);

    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->call('cartTotal')
        ->assertReturned(100);
});

it('updates account settings correctly', function(): void {
    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.first_name', 'New')
        ->set('form.last_name', 'Name')
        ->call('onUpdate');

    expect($this->customer->first_name)->toBe('New');
});

it('logs out if email is changed', function(): void {
    Mail::fake();

    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.email', 'new@email.com')
        ->call('onUpdate')
        ->assertRedirect();

    expect(Auth::check())->toBeFalse();

    $this->customer->refresh();
    expect($this->customer->email)->toBe('new@email.com');
});

it('requires the new email address to be verified after it is changed', function(): void {
    Mail::fake();
    expect($this->customer->hasVerifiedEmail())->toBeTrue();

    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.email', 'new@email.com')
        ->call('onUpdate')
        ->assertRedirect(page_url('account.login'));

    $customer = $this->customer->fresh();
    expect($customer->hasVerifiedEmail())->toBeFalse()
        ->and($customer->activation_code)->not->toBeNull()
        ->and(flash()->messages()->pluck('message')->all())->toContain(lang('igniter.user::default.settings.alert_email_changed_verify'));
    Mail::assertQueued(AnonymousTemplateMailable::class, fn($mail): bool => $mail->getTemplateCode() === 'igniter.user::mail.activation'
        && str_starts_with($mail->viewData['account_activation_link'], page_url('account.register').'?code=')
        && hash('sha256', str($mail->viewData['account_activation_link'])->after('?code=')->toString()) === $customer->activation_code
        && $mail->to[0]['address'] === 'new@email.com');
});

it('does not claim guest orders or keep api tokens when the email is changed to another address', function(): void {
    Mail::fake();
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);
    Token::createToken($this->customer, 'device', ['*']);

    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.email', 'victim@example.com')
        ->call('onUpdate');

    expect($this->customer->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($this->customer->tokens()->count())->toBe(0)
        ->and($order->fresh()->customer_id)->toBeNull();
});

it('keeps the email address verified when other settings change', function(): void {
    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.first_name', 'Changed')
        ->call('onUpdate');

    expect($this->customer->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(Auth::check())->toBeTrue();
});

it('keeps the current password when updating other settings', function(): void {
    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.first_name', 'New')
        ->call('onUpdate')
        ->assertHasNoErrors();

    $this->customer->refresh();
    expect($this->customer->first_name)->toBe('New')
        ->and(Hash::check('password', $this->customer->password))->toBeTrue()
        ->and(Hash::check('', $this->customer->password))->toBeFalse();
});

it('requires the current password to set a new password', function(): void {
    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.password', 'new-password')
        ->set('form.password_confirmation', 'new-password')
        ->call('onUpdate')
        ->assertHasErrors(['form.old_password' => 'required_with']);

    expect(Hash::check('password', $this->customer->refresh()->password))->toBeTrue();
});

it('rejects an incorrect current password', function(): void {
    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.old_password', 'wrong-password')
        ->set('form.password', 'new-password')
        ->set('form.password_confirmation', 'new-password')
        ->call('onUpdate')
        ->assertHasErrors(['form.old_password' => 'current_password']);

    expect(Hash::check('password', $this->customer->refresh()->password))->toBeTrue();
});

it('requires a new password when the current password is given', function(): void {
    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.old_password', 'password')
        ->call('onUpdate')
        ->assertHasErrors(['form.password' => 'required_with']);

    expect(Hash::check('password', $this->customer->refresh()->password))->toBeTrue();
});

it('changes the password and logs out with the correct current password', function(): void {
    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.old_password', 'password')
        ->set('form.password', 'new-password')
        ->set('form.password_confirmation', 'new-password')
        ->call('onUpdate')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(Auth::check())->toBeFalse()
        ->and(Hash::check('new-password', $this->customer->refresh()->password))->toBeTrue();
});

it('accepts the current password while the default guard is not the customer guard', function(): void {
    Livewire::actingAs($this->customer, 'igniter-customer');
    auth()->shouldUse('web');

    Livewire::test(AccountSettings::class)
        ->set('form.old_password', 'password')
        ->set('form.password', 'new-password')
        ->set('form.password_confirmation', 'new-password')
        ->call('onUpdate')
        ->assertHasNoErrors();

    expect(Hash::check('new-password', $this->customer->refresh()->password))->toBeTrue();
});

it('shows the last name error under the last name', function(): void {
    $html = Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->set('form.first_name', 'Test')
        ->set('form.last_name', '')
        ->call('onUpdate')
        ->assertHasErrors(['form.last_name'])
        ->assertHasNoErrors(['form.first_name'])
        ->html();

    expect($html)->toContain(lang('validation.required', ['attribute' => lang('igniter.user::default.settings.label_last_name')]));
});

it('loads the saved newsletter choice', function(bool $subscribed): void {
    $this->customer->update(['newsletter' => $subscribed]);

    Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->assertSet('form.newsletter', $subscribed);
})->with([true, false]);

it('gives the email field a plain placeholder, not an Alpine expression', function(): void {
    $html = Livewire::actingAs($this->customer, 'igniter-customer')
        ->test(AccountSettings::class)
        ->html();

    expect($html)->toContain('placeholder="'.lang('igniter.user::default.settings.label_email').'"')
        ->not->toContain(':placeholder=');
});
