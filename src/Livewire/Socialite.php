<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire;

use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Socialite\Classes\ProviderManager;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class Socialite extends Component
{
    use ConfigurableComponent;
    use UsesPage;

    /**
     * Button name and Font Awesome brand icon for providers whose code is not a brand name.
     */
    public const array PROVIDER_BRANDS = [
        'sign-in-with-apple' => ['name' => 'Apple', 'icon' => 'apple'],
    ];

    #[Locked]
    public string $errorPage = 'account.login';

    #[Locked]
    public string $successPage = 'account.account';

    #[Locked]
    public bool $confirm = false;

    public ?string $email = null;

    #[Locked]
    public array $links = [];

    public static function componentMeta(): array
    {
        return [
            'code' => 'igniter-orange::socialite',
            'name' => 'igniter.orange::default.component_socialite_title',
            'description' => 'igniter.orange::default.component_socialite_desc',
        ];
    }

    public function defineProperties(): array
    {
        return [
            'errorPage' => [
                'label' => 'The error page',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
            'successPage' => [
                'label' => 'The success page',
                'type' => 'select',
                'options' => self::getThemePageOptions(...),
                'validationRule' => 'required|regex:/^[a-z0-9\-_\.]+$/i',
            ],
            'confirm' => [
                'label' => 'Display email confirmation form',
                'type' => 'switch',
            ],
        ];
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.socialite');
    }

    public function mount(): void
    {
        $this->links = $this->loadLinks();
    }

    public function onConfirmEmail(): ?RedirectResponse
    {
        $manager = resolve(ProviderManager::class);

        throw_unless($providerData = $manager->getProviderData(), ValidationException::withMessages([
            'email' => 'Missing social provider data',
        ]));

        $this->validate([
            'email' => 'required|email:filter|max:96|unique:customers,email',
        ], [], [
            'email' => lang('lang:igniter.user::default.reset.label_email'),
        ]);

        $providerData->user->email = $this->email;

        $manager->setProviderData($providerData);

        return $manager->completeCallback();
    }

    public function providerName(string $code): string
    {
        if ($name = self::PROVIDER_BRANDS[$code]['name'] ?? null) {
            return $name;
        }

        $info = collect(resolve(ProviderManager::class)->listProviders())->firstWhere('code', $code);

        return lang($info['label'] ?? Str::headline($code));
    }

    public function providerIcon(string $code): string
    {
        return self::PROVIDER_BRANDS[$code]['icon'] ?? $code;
    }

    protected function loadLinks()
    {
        return resolve(ProviderManager::class)->listProviderLinks()->mapWithKeys(fn($url, $code): array => [$code => $url.'?success='.page_url($this->successPage).'&error='.page_url($this->errorPage)])->all();
    }
}
