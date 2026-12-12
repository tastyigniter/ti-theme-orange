<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire;

use Igniter\Frontend\Models\CaptchaSettings;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Orange\Livewire\Captcha;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

it('initialize component correctly', function(): void {
    $component = new Captcha;

    expect(class_uses_recursive($component))
        ->toContain(ConfigurableComponent::class)
        ->and($component->apiKey)->toBe('')
        ->and($component->lang)->toBe('');
});

it('returns correct component meta', function(): void {
    $meta = Captcha::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::captcha')
        ->and($meta['name'])->toBe('igniter.orange::default.component_captcha_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_captcha_desc');
});

it('mounts correctly', function(): void {
    Livewire::test(Captcha::class)
        ->assertSet('apiKey', '')
        ->assertSet('lang', 'en');
});

it('renders the site key and never the secret key', function(): void {
    CaptchaSettings::set(['api_site_key' => 'public-site-key', 'api_secret_key' => 'top-secret-key']);

    $component = Livewire::test(Captcha::class)
        ->assertSet('apiKey', 'public-site-key')
        ->assertSeeHtml('data-sitekey="public-site-key"')
        ->assertDontSeeHtml('top-secret-key');

    expect(json_encode($component->snapshot))->not->toContain('top-secret-key');
});

it('does not let the browser change the captcha key', function(): void {
    Livewire::test(Captcha::class)->set('apiKey', 'other-key');
})->throws(CannotUpdateLockedPropertyException::class);
