<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire;

use Igniter\Flame\Exception\ApplicationException;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Livewire\Forms\RegisterForm;
use Igniter\User\Actions\RegisterCustomer;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

final class Register extends Component
{
    use ConfigurableComponent;
    use UsesPage;

    public RegisterForm $form;

    #[Url(as: 'code')]
    public string $activationCode = '';

    #[Locked]
    public string $activationPage = 'account.register';

    #[Locked]
    public ?string $agreeTermsSlug = null;

    #[Locked]
    public bool $requireRegistrationTerms = false;

    #[Locked]
    public bool $registrationAllowed = true;

    #[Locked]
    public string $redirectPage = 'account.account';

    #[Locked]
    public string $loginPage = 'account.login';

    public static function componentMeta(): array
    {
        return [
            'code' => 'igniter-orange::register',
            'name' => 'igniter.orange::default.component_register_title',
            'description' => 'igniter.orange::default.component_register_desc',
        ];
    }

    public function defineProperties(): array
    {
        return [
            'agreeTermsSlug' => [
                'label' => 'Static page for the registration terms and conditions. Leave empty to disable.',
                'type' => 'select',
                'options' => self::getStaticPageOptions(...),
                'comment' => 'If set, require customers to agree to terms before registering',
                'validationRule' => 'sometimes|alpha_dash',
            ],
            'redirectPage' => [
                'label' => 'Page to redirect to after a successful registration.',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
            'activationPage' => [
                'label' => 'Page to redirect to when the user clicks the activation link.',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
            'loginPage' => [
                'label' => 'Page to redirect to when the user clicks the login button.',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
        ];
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.register');
    }

    public function mount(): void
    {
        $this->registrationAllowed = $this->registrationIsAllowed();
        $this->requireRegistrationTerms = $this->registrationTermsAreRequired();

        if ($this->activationCode !== '') {
            $this->onActivate();
        }
    }

    public function onRegister()
    {
        throw_unless($this->registrationIsAllowed(),
            new ApplicationException(lang('igniter.user::default.login.alert_registration_disabled')));

        $this->form->validate();

        $action = resolve(RegisterCustomer::class);
        $customer = $action->handle($this->form->except(['password_confirm', 'terms']));

        if ($customer->is_activated) {
            $customer->mailSendRegistration(['account_login_link' => page_url($this->loginPage)]);
        } else {
            $customer->mailSendEmailVerification([
                'account_activation_link' => page_url($this->activationPage).'?code='.$customer->getActivationCode(),
            ]);
        }

        $customer->is_activated
            ? flash()->success(lang('igniter.user::default.login.alert_account_created'))
            : flash()->overlay(lang('igniter.user::default.login.alert_account_activation'));

        return $customer->is_activated
            ? redirect()->intended($this->safeRedirectUrl(get('redirect'), page_url($this->redirectPage)))
            : redirect()->to($this->safeRedirectUrl(get('redirect'), page_url($this->loginPage)));
    }

    public function registrationIsAllowed(): bool
    {
        return (bool)setting('allow_registration', true);
    }

    public function registrationTermsAreRequired(): bool
    {
        return $this->agreeTermsSlug !== null && $this->agreeTermsSlug !== '';
    }

    /**
     * The redirect query parameter comes from the request, so only paths on this
     * site are followed. Anything else, such as https://evil.test or
     * //evil.test, falls back to the configured page.
     */
    protected function safeRedirectUrl(mixed $url, string $fallback): string
    {
        if (!is_string($url) || $url === '' || preg_match('/[\\\\\x00-\x1F]/', $url)) {
            return $fallback;
        }

        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $url;
        }

        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($host) && in_array($scheme, ['http', 'https'], true)
        && strcasecmp($host, (string)parse_url(url('/'), PHP_URL_HOST)) === 0
            ? $url
            : $fallback;
    }

    public function onActivate()
    {
        $this->validate([
            'activationCode' => ['required', 'string'],
        ], [], [
            'code' => lang('igniter.user::default.reset.alert_no_activation_code'),
        ]);

        $action = resolve(RegisterCustomer::class);
        $customer = $action->activate($this->activationCode);

        $customer->mailSendRegistration(['account_login_link' => page_url($this->loginPage)]);

        return redirect()->to(page_url($this->redirectPage));
    }
}
