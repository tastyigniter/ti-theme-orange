<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire\Utils;

use Igniter\Cart\Models\Menu;
use Igniter\Orange\Livewire\CartItemModal;
use Igniter\Orange\Livewire\Register;
use Igniter\Orange\Livewire\Utils\Modal;
use Igniter\System\Facades\Assets;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

it('initializes modal component correctly', function(): void {
    Livewire::test(Modal::class)
        ->assertSet('component', null)
        ->assertSet('arguments', [])
        ->assertSet('activeModal', null);
});

it('adds modal.js asset on mount', function(): void {
    Assets::partialMock()->shouldReceive('addJs')->with('igniter-orange::/js/modal.js', 'modal-js')->once();

    Livewire::test(Modal::class);
});

it('shows modal with correct component and arguments', function(): void {
    $menuId = Menu::factory()->create()->getKey();

    Livewire::test(Modal::class)
        ->call('showModal', CartItemModal::class, ['menuId' => $menuId])
        ->assertSet('component', CartItemModal::class)
        ->assertSet('arguments', ['menuId' => $menuId])
        ->assertSet('activeModal', 'orange-modal-'.md5(CartItemModal::class.serialize(['menuId' => $menuId])));
});

it('resets modal correctly', function(): void {
    $menuId = Menu::factory()->create()->getKey();

    Livewire::test(Modal::class)
        ->call('showModal', CartItemModal::class, ['menuId' => $menuId])
        ->call('resetModal')
        ->assertSet('component', null)
        ->assertSet('arguments', [])
        ->assertSet('activeModal', null);
});

it('renders modal view', function(): void {
    Livewire::test(Modal::class)
        ->assertViewIs('igniter-orange::livewire.utils.modal');
});

it('refuses components that are not modals', function(?string $component): void {
    Livewire::test(Modal::class)
        ->call('showModal', $component, ['activationPage' => 'https://attacker.example'])
        ->assertForbidden();
})->with([
    'page component' => ['igniter-orange::register'],
    'page component class' => [Register::class],
    'unknown component' => ['unknown-component'],
    'no component' => [null],
]);

it('drops arguments for locked properties', function(): void {
    $menuId = Menu::factory()->create()->getKey();

    Livewire::test(Modal::class)
        ->call('showModal', 'igniter-orange::cart-item-modal', ['menuId' => $menuId, 'price' => 0.01, 'thumbWidth' => 9999])
        ->assertSet('arguments', ['menuId' => $menuId]);
});

it('does not let the browser set the component directly', function(string $property, mixed $value): void {
    expect(fn() => Livewire::test(Modal::class)->set($property, $value))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    ['component', 'igniter-orange::register'],
    ['arguments', ['activationPage' => 'https://attacker.example']],
]);
