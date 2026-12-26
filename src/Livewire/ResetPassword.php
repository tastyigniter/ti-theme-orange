<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire;

use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\User\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class ResetPassword extends Component
{
    use ConfigurableComponent;
    use UsesPage;

    /** Reset emails allowed for one email address */
    public const int EMAIL_MAX_ATTEMPTS = 1;

    public const int EMAIL_DECAY_SECONDS = 60;

    /** Reset emails allowed from one IP address, whatever the email address */
    public const int IP_MAX_ATTEMPTS = 5;

    public const int IP_DECAY_SECONDS = 3600;

    /** The reset password page*/
    #[Locked]
    public string $resetPage = 'account.reset';

    /** The login page*/
    #[Locked]
    public string $loginPage = 'account.login';

    public ?string $email = null;

    public ?string $resetCode = null;

    public ?string $password = null;

    public ?string $password_confirmation = null;

    #[Locked]
    public ?string $message = null;

    public static function componentMeta(): array
    {
        return [
            'code' => 'igniter-orange::reset-password',
            'name' => 'igniter.orange::default.component_reset_password_title',
            'description' => 'igniter.orange::default.component_reset_password_desc',
        ];
    }

    public function defineProperties(): array
    {
        return [
            'resetPage' => [
                'label' => 'Page to generate the reset password link. The selected page _permalink_ should contain the `code` parameter.',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
            'loginPage' => [
                'label' => 'Page to redirect to after the password has been reset also used to generate the login link.',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
        ];
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.reset-password');
    }

    public function mount(): void
    {
        $this->resetCode = request()->route()->parameter('code');
    }

    public function onForgotPassword(): void
    {
        $this->validate([
            'email' => 'required|email:filter|max:96',
        ], [], [
            'email' => lang('igniter.user::default.reset.label_email'),
        ]);

        $this->limitForgotPassword();

        (new Timebox)->call(function(): void {
            /** @var null|Customer $customer */
            $customer = Customer::whereEmail($this->email)->first();
            if ($customer && $customer->enabled()) {
                $resetCode = $customer->resetPassword();
                $customer->mailSendResetPasswordRequest([
                    'reset_code' => $resetCode,
                    'reset_link' => page_url($this->resetPage, ['code' => $resetCode]),
                    'account_login_link' => page_url($this->loginPage),
                ]);
            }

            $this->reset();

            $this->message = lang('igniter.user::default.reset.alert_reset_request_success');
        }, microseconds: (int) config('igniter-auth.timeboxDuration', 2_000_000));
    }

    /**
     * Applies to every email address, so the form does not reveal which ones have an account.
     */
    protected function limitForgotPassword(): void
    {
        $email = Str::lower(Str::transliterate(trim((string)$this->email)));

        // The email address goes first, so sending the form twice does not use up the IP address limit
        throw_if(
            RateLimiter::increment('igniter.orange.forgot-password:'.hash('sha256', $email), self::EMAIL_DECAY_SECONDS) > self::EMAIL_MAX_ATTEMPTS
            || RateLimiter::increment('igniter.orange.forgot-password-ip:'.request()->ip(), self::IP_DECAY_SECONDS) > self::IP_MAX_ATTEMPTS,
            ValidationException::withMessages(['email' => lang('igniter.orange::default.alert_reset_request_throttled')]),
        );
    }

    public function onResetPassword()
    {
        $this->validate([
            'resetCode' => 'required',
            'password' => 'required|confirmed',
            'password_confirmation' => 'required',
        ], [], [
            'resetCode' => lang('igniter.user::default.reset.label_code'),
            'password' => lang('igniter.user::default.reset.label_password'),
            'password_confirmation' => lang('igniter.user::default.reset.label_password_confirm'),
        ]);

        /** @var null|Customer $customer */
        $customer = Customer::whereResetCode($this->resetCode)->first();

        if (!$customer || !$customer->completeResetPassword($this->resetCode, $this->password)) {
            throw ValidationException::withMessages(['password' => lang('igniter.user::default.reset.alert_reset_failed')]);
        }

        $customer->mailSendResetPassword(['account_login_link' => page_url($this->loginPage)]);

        flash()->success(lang('igniter.user::default.reset.alert_reset_success'));

        return $this->redirect(page_url($this->loginPage));
    }
}
