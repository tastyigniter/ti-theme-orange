<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire;

use Igniter\Frontend\Models\CaptchaSettings;
use Igniter\Main\Traits\ConfigurableComponent;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Captcha extends Component
{
    use ConfigurableComponent;

    #[Locked]
    public string $apiKey = '';

    #[Locked]
    public string $lang = '';

    public static function componentMeta(): array
    {
        return [
            'code' => 'igniter-orange::captcha',
            'name' => 'igniter.orange::default.component_captcha_title',
            'description' => 'igniter.orange::default.component_captcha_desc',
        ];
    }

    public function mount(): void
    {
        // The site key is public; the secret key must never reach the browser
        $this->apiKey = (string)CaptchaSettings::get('api_site_key', ''); // @phpstan-ignore arguments.count
        $this->lang = CaptchaSettings::getLang();
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.captcha');
    }
}
