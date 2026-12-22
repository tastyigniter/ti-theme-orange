<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire\Utils;

use Igniter\Orange\Contracts\ModalComponentInterface;
use Igniter\System\Facades\Assets;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Exceptions\ComponentNotFoundException;
use Livewire\Mechanisms\ComponentRegistry;
use ReflectionProperty;

final class Modal extends Component
{
    #[Locked]
    public ?string $component = null;

    #[Locked]
    public array $arguments = [];

    #[Locked]
    public ?string $activeModal = null;

    public function mount(): void
    {
        Assets::addJs('igniter-orange::/js/modal.js', 'modal-js');
    }

    /**
     * Any visitor can dispatch this event with a component and arguments of their choice, so
     * only modal components can be opened and their locked properties cannot be set.
     */
    #[On('showModal')]
    public function showModal(?string $component, array $arguments = []): void
    {
        $componentClass = $this->findModalClass($component);

        abort_if(is_null($componentClass), 403);

        $arguments = array_filter(
            $arguments,
            fn(int|string $name): bool => !$this->isLockedProperty($componentClass, (string)$name),
            ARRAY_FILTER_USE_KEY,
        );

        $this->component = $component;
        $this->arguments = $arguments;

        $this->activeModal = 'orange-modal-'.md5($component.serialize($arguments));

        $this->dispatch('showActiveModal', id: $this->activeModal);
    }

    #[On('resetModal')]
    public function resetModal(): void
    {
        $this->reset();
    }

    /**
     * @return class-string|null
     */
    protected function findModalClass(?string $component): ?string
    {
        if (blank($component)) {
            return null;
        }

        try {
            $componentClass = resolve(ComponentRegistry::class)->getClass($component);
        } catch (ComponentNotFoundException) {
            return null;
        }

        return is_subclass_of($componentClass, ModalComponentInterface::class) ? $componentClass : null;
    }

    /**
     * @param class-string $componentClass
     */
    protected function isLockedProperty(string $componentClass, string $name): bool
    {
        return property_exists($componentClass, $name)
            && (new ReflectionProperty($componentClass, $name))->getAttributes(Locked::class) !== [];
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.utils.modal');
    }
}
