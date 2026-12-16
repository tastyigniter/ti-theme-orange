<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire;

use Igniter\Flame\Exception\ApplicationException;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\Livewire\Concerns\UsesCaptcha;
use Igniter\Orange\Livewire\Forms\RegisterForm;
use Igniter\User\Actions\RegisterCustomer;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

final class Register extends Component
{
    use ConfigurableComponent;
    use UsesCaptcha;
    use UsesPage;

    public RegisterForm $form;

    #[Url(as: 'code')]
    public string $activationCode = '';

    /**
     * The account password, asked for when the verification link is opened
     * outside the browser that registered the account.
     */
    public string $activationPassword = '';

    #[Locked]
    public bool $activationRequiresPassword = false;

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

    /**
     * Page name or same-site URL to go to after signing up, from the ?redirect= query parameter.
     */
    #[Url]
    public string $redirect = '';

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
        ] + $this->captchaProperties();
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.register');
    }

    public function mount(): void
    {
        $this->registrationAllowed = $this->registrationIsAllowed();
        $this->requireRegistrationTerms = $this->registrationTermsAreRequired();

        if ($this->activationCode === '') {
            return;
        }

        // Anyone can register with someone else's email address, so a link opened
        // in another browser only verifies once the account password is entered.
        $this->activationRequiresPassword = resolve(RegisterCustomer::class)->requiresPasswordToActivate($this->activationCode);

        if (!$this->activationRequiresPassword) {
            // An unknown or used link leaves the customer on the register page with the reason
            try {
                $this->onActivate();
            } catch (ApplicationException $ex) {
                flash()->error($ex->getMessage())->now();
            }
        }
    }

    public function onRegister()
    {
        throw_unless($this->registrationIsAllowed(),
            new ApplicationException(lang('igniter.user::default.login.alert_registration_disabled')));

        $this->form->validate();
        $this->validateCaptcha();

        $action = resolve(RegisterCustomer::class);
        $customer = $action->handle($this->form->except(['password_confirm', 'terms']));

        // Every new customer must verify the email address before signing in.
        $customer->sendEmailVerification(fn(string $code): string => $this->activationLink($code));

        flash()->overlay(lang('igniter.user::default.login.alert_account_activation'));

        $loginUrl = page_url($this->loginPage);

        return redirect()->to($this->redirect !== '' ? safe_redirect_url(page_url($this->redirect), $loginUrl) : $loginUrl);
    }

    protected function activationLink(string $code): string
    {
        return page_url($this->activationPage).'?code='.$code;
    }

    public function registrationIsAllowed(): bool
    {
        return (bool)setting('allow_registration', true);
    }

    public function registrationTermsAreRequired(): bool
    {
        return $this->agreeTermsSlug !== null && $this->agreeTermsSlug !== '';
    }

    public function onActivate()
    {
        $this->validate([
            'activationCode' => ['required', 'string'],
        ], [], [
            'code' => lang('igniter.user::default.reset.alert_no_activation_code'),
        ]);

        $action = resolve(RegisterCustomer::class);

        $password = null;
        if ($action->requiresPasswordToActivate($this->activationCode)) {
            $this->activationRequiresPassword = true;
            $this->validate([
                'activationPassword' => ['required', 'string', 'max:255'],
            ], [], [
                'activationPassword' => lang('igniter.user::default.login.label_password'),
            ]);
            $password = $this->activationPassword;
        }

        $customer = $action->activate($this->activationCode, $password);

        $customer->mailSendRegistration(['account_login_link' => page_url($this->loginPage)]);

        if (!$customer->is_activated) {
            flash()->overlay(lang('igniter.user::default.login.alert_account_pending_approval'));

            return redirect()->to(page_url($this->loginPage));
        }

        flash()->success(lang('igniter.user::default.login.alert_email_verified'));

        return redirect()->to(page_url($this->redirectPage));
    }
}
