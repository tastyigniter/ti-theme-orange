<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire\Concerns;

use Igniter\Frontend\Models\CaptchaSettings;
use Igniter\Main\Classes\BlockManager;
use Igniter\Main\Classes\ThemeManager;
use Igniter\Orange\Livewire\Contact;
use Igniter\Orange\Livewire\Register;
use Igniter\User\Models\Customer;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/** Stands in for Google: only 'good-token' passes, and every checked token is recorded. */
function fakeRecaptcha(): object
{
    $verifier = new class
    {
        public array $checked = [];

        public function verifyResponse($response, $clientIp = null): bool
        {
            $this->checked[] = $response;

            return $response === 'good-token';
        }
    };

    app()->instance('recaptcha', $verifier);

    return $verifier;
}

function fillContactForm($component)
{
    return $component
        ->set('subject', 'General Enquiry')
        ->set('email', 'test@example.com')
        ->set('fullName', 'John Doe')
        ->set('telephone', '1234567890')
        ->set('comment', 'Hello');
}

it('leaves the forms without a captcha unless the block switches it on', function(string $component): void {
    expect((new $component)->useCaptcha)->toBeFalse()
        ->and((new $component)->defineProperties())->toHaveKey('useCaptcha');

    Livewire::test($component)->assertDontSeeHtml('data-captcha');
})->with(['contact' => [Contact::class], 'register' => [Register::class]]);

it('shows the captcha with the site key when the block switches it on', function(): void {
    CaptchaSettings::set('api_site_key', 'site-key-123');

    Livewire::test(Contact::class, ['useCaptcha' => true])
        ->assertSeeHtml('data-captcha')
        ->assertSeeHtml('site-key-123')
        ->assertSeeHtml('https://www.google.com/recaptcha/api.js?render=explicit');
});

it('refuses a contact message without a passed captcha', function(): void {
    Mail::fake();
    $verifier = fakeRecaptcha();

    fillContactForm(Livewire::test(Contact::class, ['useCaptcha' => true]))
        ->call('onSubmit')
        ->assertHasErrors(['captchaResponse'])
        ->assertSet('message', null)
        ->assertDispatched('captcha-reset');

    fillContactForm(Livewire::test(Contact::class, ['useCaptcha' => true]))
        ->set('captchaResponse', 'bad-token')
        ->call('onSubmit')
        ->assertHasErrors(['captchaResponse'])
        ->assertSet('captchaResponse', '');

    expect($verifier->checked)->toBe(['', 'bad-token']);
    Mail::assertNothingQueued();
});

it('sends a contact message once the captcha is passed and keeps the captcha on', function(): void {
    Mail::fake();
    fakeRecaptcha();

    fillContactForm(Livewire::test(Contact::class, ['useCaptcha' => true]))
        ->set('captchaResponse', 'good-token')
        ->call('onSubmit')
        ->assertHasNoErrors()
        ->assertSet('message', lang('igniter.orange::default.contact.alert_contact_sent'))
        ->assertSet('useCaptcha', true);

    Mail::assertQueuedCount(1);
});

it('does not spend the captcha token on a form that fails its own checks', function(): void {
    $verifier = fakeRecaptcha();

    Livewire::test(Contact::class, ['useCaptcha' => true])
        ->set('captchaResponse', 'good-token')
        ->call('onSubmit')
        ->assertHasErrors(['email'])
        ->assertHasNoErrors(['captchaResponse'])
        ->assertSet('captchaResponse', 'good-token');

    expect($verifier->checked)->toBe([]);
});

it('does not let the browser switch the captcha off', function(): void {
    Livewire::test(Contact::class, ['useCaptcha' => true])->set('useCaptcha', false);
})->throws(CannotUpdateLockedPropertyException::class);

it('refuses a registration without a passed captcha', function(): void {
    Mail::fake();
    fakeRecaptcha();

    $register = fn(string $token) => Livewire::test(Register::class, ['useCaptcha' => true])
        ->set('form.first_name', 'John')
        ->set('form.last_name', 'Doe')
        ->set('form.email', 'captcha@example.com')
        ->set('form.password', 'password')
        ->set('form.password_confirmation', 'password')
        ->set('form.telephone', '123456789')
        ->set('captchaResponse', $token)
        ->call('onRegister');

    $register('bad-token')->assertHasErrors(['captchaResponse']);
    expect(Customer::query()->where('email', 'captcha@example.com')->exists())->toBeFalse();

    $register('good-token')->assertHasNoErrors()->assertRedirect();
    expect(Customer::query()->where('email', 'captcha@example.com')->exists())->toBeTrue();
});

it('offers featured locations as a page builder block', function(): void {
    $theme = resolve(ThemeManager::class)->findTheme('igniter-orange');
    $block = resolve(BlockManager::class)->findBlock($theme, 'featured-locations', 'home');

    expect($block)->not->toBeNull()
        ->and($block->getComponentCode())->toBe('igniter-orange::featured-locations')
        ->and($block->defineFields())->toHaveKeys(['title', 'limit', 'itemsPerRow', 'showThumb', 'menusPage']);
});
