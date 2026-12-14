<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire\Concerns;

use Igniter\Frontend\Models\CaptchaSettings;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

/**
 * Protects a form with a reCAPTCHA checkbox, switched on per block in the page builder.
 *
 * The form shows the widget with `@include('igniter-orange::includes.captcha.livewire')`
 * and calls validateCaptcha() once its own fields are valid: Google checks a token
 * only once, so it is not spent on a submit that fails for another reason.
 */
trait UsesCaptcha
{
    /** Set from the block settings only, so the browser cannot switch the check off. */
    #[Locked]
    public bool $useCaptcha = false;

    /** The token the reCAPTCHA widget hands over when the visitor passes it. */
    public string $captchaResponse = '';

    protected function captchaProperties(): array
    {
        return [
            'useCaptcha' => [
                'label' => 'igniter.orange::default.label_use_captcha',
                'comment' => 'igniter.orange::default.help_use_captcha',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
        ];
    }

    public function captchaSiteKey(): string
    {
        return (string)CaptchaSettings::get('api_site_key', ''); // @phpstan-ignore arguments.count
    }

    public function captchaLang(): string
    {
        return CaptchaSettings::getLang();
    }

    protected function validateCaptcha(): void
    {
        if (!$this->useCaptcha) {
            return;
        }

        $response = $this->captchaResponse;

        // A checked token is used up, so the widget must hand over a new one next time
        $this->captchaResponse = '';
        $this->dispatch('captcha-reset', id: $this->getId());

        Validator::make(
            ['captchaResponse' => $response],
            ['captchaResponse' => ['recaptcha']],
            attributes: ['captchaResponse' => lang('igniter.orange::default.label_captcha')],
        )->validate();
    }
}
