<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire;

use Igniter\Flame\Exception\ApplicationException;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Livewire\Forms\LoginForm;
use Igniter\User\Actions\LoginCustomer;
use Igniter\User\Actions\SendEmailVerification;
use Igniter\User\Exceptions\EmailNotVerifiedException;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

final class Login extends Component
{
    use ConfigurableComponent;
    use UsesPage;

    public LoginForm $form;

    #[Locked]
    public bool $registrationAllowed = true;

    #[Locked]
    public string $redirectPage = 'account.account';

    #[Locked]
    public bool $intendedRedirect = true;

    #[Locked]
    public string $activationPage = 'account.register';

    #[Locked]
    public bool $showResendVerification = false;

    #[Url]
    public string $redirect = '';

    public static function componentMeta(): array
    {
        return [
            'code' => 'igniter-orange::login',
            'name' => 'igniter.orange::default.component_login_title',
            'description' => 'igniter.orange::default.component_login_desc',
        ];
    }

    public function defineProperties(): array
    {
        return [
            'redirectPage' => [
                'label' => 'Page to redirect to after login.',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
            'intendedRedirect' => [
                'label' => 'Force redirect to the previous page, this will override the redirect page.',
                'type' => 'switch',
                'default' => true,
                'validationRule' => 'required|boolean',
            ],
            'activationPage' => [
                'label' => 'Page with the registration component that verifies the email address link.',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
        ];
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.login');
    }

    public function mount(): void
    {
        $this->registrationAllowed = (bool)setting('allow_registration', true);

        if ($this->intendedRedirect && $intendedRedirectUrl = $this->getRedirectIntendedUrl()) {
            redirect()->setIntendedUrl($intendedRedirectUrl);
        }
    }

    public function customer(): ?Customer
    {
        if (!Auth::check()) {
            return null;
        }

        return Auth::getUser();
    }

    public function onLogin(): void
    {
        $this->form->validate();

        rescue(function(): void {
            resolve(LoginCustomer::class, [
                'credentials' => $this->form->except('remember'),
                'remember' => $this->form->remember,
            ])->handle();

            $redirectUrl = $this->redirect !== '' ? safe_redirect_url(page_url($this->redirect), '') : '';

            if ($redirectUrl !== '') {
                $this->redirect($redirectUrl);
            } else {
                $this->intendedRedirect
                    ? $this->redirectIntended(page_url($this->redirectPage))
                    : $this->redirect(page_url($this->redirectPage));
            }
        }, function(Throwable $e): never {
            $this->showResendVerification = $e instanceof EmailNotVerifiedException;

            throw ValidationException::withMessages(['form.email' => $e->getMessage()]);
        });
    }

    public function onResendVerification(): void
    {
        $this->validateOnly('form.email');

        try {
            resolve(SendEmailVerification::class)->handle(
                $this->form->email,
                fn(string $code): string => page_url($this->activationPage).'?code='.$code,
            );
        } catch (ApplicationException $e) {
            throw ValidationException::withMessages(['form.email' => $e->getMessage()]);
        }

        $this->showResendVerification = false;

        flash()->success(lang('igniter.user::default.login.alert_verification_sent'));
    }

    protected function getRedirectIntendedUrl(): ?string
    {
        if (redirect()->getIntendedUrl()) {
            return null;
        }

        $previousUrl = url()->previous();
        if (!$previousUrl || $previousUrl === url()->current() || safe_redirect_url($previousUrl, '') === '') {
            return null;
        }

        // Asset requests (the combined /_assets/ files) also become the session's previous URL
        if (str_starts_with((string)parse_url($previousUrl, PHP_URL_PATH), '/_assets/')) {
            return null;
        }

        return $previousUrl;
    }
}
