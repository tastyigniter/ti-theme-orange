<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire;

use Igniter\Cart\Classes\AbstractOrderType;
use Igniter\Cart\Classes\CartManager;
use Igniter\Cart\Facades\Cart;
use Igniter\Cart\Models\Menu;
use Igniter\Cart\Models\MenuItemOption;
use Igniter\Cart\Models\MenuOption;
use Igniter\Cart\Models\MenuOptionValue;
use Igniter\Local\Facades\Location;
use Igniter\Local\Models\Location as LocationModel;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Orange\Livewire\CartItemModal;
use Livewire\Livewire;

beforeEach(function(): void {
    $this->location = LocationModel::factory()->create();
    $this->orderTypeMock = $this->mock(AbstractOrderType::class);
    $this->orderTypeMock->shouldReceive('getCode')->andReturn(LocationModel::COLLECTION);
    $this->orderTypeMock->shouldReceive('isDisabled')->andReturnFalse();
    Location::shouldReceive('getId')->andReturn($this->location->getKey());
    Location::shouldReceive('current')->andReturn($this->location);
    Location::shouldReceive('orderType')->andReturn(LocationModel::DELIVERY);
    Location::shouldReceive('getOrderType')->andReturn($this->orderTypeMock);
    Location::shouldReceive('orderTypeIsDelivery')->andReturnFalse();
    Location::shouldReceive('checkNoOrderTypeAvailable')->andReturnFalse();
    Location::shouldReceive('checkOrderTime')->andReturnTrue();
    Location::shouldReceive('orderDateTime')->andReturn(now());
});

it('initialize component correctly', function(): void {
    $component = new CartItemModal;

    expect(class_uses_recursive($component))
        ->toContain(ConfigurableComponent::class)
        ->and($component->menuId)->toBeNull()
        ->and($component->rowId)->toBeNull()
        ->and($component->quantity)->toBeNull()
        ->and($component->comment)->toBeNull()
        ->and($component->menuOptions)->toBeArray()
        ->and($component->price)->toBe(0.0)
        ->and($component->total)->toBe(0.0)
        ->and($component->minQuantity)->toBeNull()
        ->and($component->showThumb)->toBeTrue()
        ->and($component->thumbWidth)->toBe(720)
        ->and($component->thumbHeight)->toBe(300)
        ->and($component->hideZeroOptionPrices)->toBeFalse()
        ->and($component->limitOptionsValues)->toBe(6);
});

it('returns correct component meta', function(): void {
    $meta = CartItemModal::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::cart-item-modal')
        ->and($meta['name'])->toBe('igniter.orange::default.component_cart_item_modal_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_cart_item_modal_desc');
});

it('defines properties correctly', function(): void {
    $component = new CartItemModal;
    $properties = $component->defineProperties();

    expect(array_keys($properties))->toContain(
        'showThumb',
        'thumbWidth',
        'thumbHeight',
        'hideZeroOptionPrices',
        'limitOptionsValues',
    );
});

it('can mount and prepare props', function(): void {
    $menu = Menu::factory()->create();
    $cartItem = Cart::add([
        'id' => $menu->getKey(),
        'name' => 'Test Item',
        'price' => 10,
    ], 1);

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey(), 'rowId' => $cartItem->rowId])
        ->assertSet('menuId', $menu->getKey())
        ->assertSet('rowId', $cartItem->rowId)
        ->assertSet('quantity', $menu->minimum_qty)
        ->assertSet('comment', null)
        ->assertSet('menuOptions', [])
        ->assertNotSet('price', 0)
        ->assertSet('total', 0)
        ->assertSet('minQuantity', $menu->minimum_qty);
});

it('can save cart item', function(): void {
    $menu = Menu::factory()->create();

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey()])
        ->set('quantity', $menu->minimum_qty * 2)
        ->set('comment', 'No onions')
        ->set('menuOptions', ['option1', 'option2'])
        ->call('onSave')
        ->assertDispatched('hideModal');
});

it('throws exception when saving cart item fails', function(): void {
    $menu = Menu::factory()->create();

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey()])
        ->set('quantity', 0)
        ->call('onSave')
        ->assertHasErrors(['menuOptions']);
});

it('throws exception when required menu option is not selected', function(): void {
    $menu = Menu::factory()->create();
    $option = MenuOption::factory()->create(['display_type' => 'select']);
    $menuOption = $menu->menu_options()->create([
        'option_id' => $option->getKey(),
        'is_required' => true,
    ]);

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey()])
        ->set('quantity', $menu->minimum_qty)
        ->set('menuOptions', [
            $menuOption->getKey() => ['option_values' => ['not-numeric', '']],
        ])
        ->call('onSave')
        ->assertHasErrors(['menuOptions.'.$menuOption->getKey()]);
});

it('saves cart item with checkbox menu option', function(): void {
    $menu = Menu::factory()->create();
    $option = MenuOption::factory()->create(['display_type' => 'checkbox']);
    $menuOption = $menu->menu_options()->create(['option_id' => $option->getKey()]);
    $menuOptionValue = $menuOption->menu_option_values()->create(['option_value_id' => 1, 'price' => 10]);

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey()])
        ->set('quantity', $menu->minimum_qty)
        ->set('menuOptions', [
            $menuOption->getKey() => ['option_values' => [$menuOptionValue->getKey()]],
        ])
        ->call('onSave')
        ->assertDispatched('hideModal');
});

it('returns current location id', function(): void {
    $menu = Menu::factory()->create();

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey()])
        ->call('getLocationId')
        ->assertReturned($this->location->getKey());
});

it('returns cart item option quantity type value', function(): void {
    $menu = Menu::factory()->create();
    $cartItem = Cart::add([
        'id' => $menu->getKey(),
        'name' => 'Test Item',
        'price' => 10,
        'options' => [
            [
                'id' => 111,
                'name' => 'Size',
                'values' => [
                    [
                        'id' => 1113,
                        'name' => 'Large',
                        'price' => 2.00,
                    ],
                ],
            ],
        ],
    ], 1);

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey(), 'rowId' => $cartItem->rowId])
        ->call('getOptionQuantityTypeValue', 1113)
        ->assertReturned(1);
});

function createSubOrComboMenu(): array
{
    $menu = Menu::factory()->create(['menu_price' => 8, 'minimum_qty' => 1]);
    $makeGroup = function(string $displayType, array $values, int $priority, array $linkedValueIds = []) use ($menu): MenuItemOption {
        $option = MenuOption::factory()->create(['display_type' => $displayType]);
        $menuOption = $menu->menu_options()->create(['option_id' => $option->getKey(), 'is_required' => true, 'priority' => $priority]);
        foreach ($values as $name => $price) {
            $optionValue = MenuOptionValue::factory()->create(['option_id' => $option->getKey(), 'name' => $name, 'price' => $price]);
            $menuOption->menu_option_values()->create(['option_value_id' => $optionValue->getKey()]);
        }

        $menuOption->linkedOptionValues()->attach($linkedValueIds);

        return $menuOption->fresh(['menu_option_values']);
    };

    $mealType = $makeGroup('radio', ['Sub only' => 0, 'Combo' => 4], 1);
    $combo = $mealType->menu_option_values->firstWhere('name', 'Combo');

    return [
        'menu' => $menu,
        'mealType' => $mealType,
        'subOnly' => $mealType->menu_option_values->firstWhere('name', 'Sub only'),
        'drink' => $makeGroup('radio', ['Cola' => 1, 'Water' => 0], 2, [$combo->getKey()]),
        'side' => $makeGroup('select', ['Fries' => 0, 'Salad' => 1], 3, [$combo->getKey()]),
        'combo' => $combo,
    ];
}

it('saves a sub only item without the hidden combo groups', function(): void {
    ['menu' => $menu, 'mealType' => $mealType, 'subOnly' => $subOnly] = createSubOrComboMenu();

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey()])
        ->set('quantity', $menu->minimum_qty)
        ->set('menuOptions', [
            $mealType->getKey() => ['option_values' => (string)$subOnly->getKey()],
        ])
        ->call('onSave')
        ->assertHasNoErrors()
        ->assertDispatched('hideModal');

    expect(resolve(CartManager::class)->getCart()->content()->first()->options->pluck('id')->all())->toBe([$mealType->getKey()]);
});

it('saves a combo item with its drink and side', function(): void {
    ['menu' => $menu, 'mealType' => $mealType, 'combo' => $combo, 'drink' => $drink, 'side' => $side] = createSubOrComboMenu();

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey()])
        ->set('quantity', $menu->minimum_qty)
        ->set('menuOptions', [
            $mealType->getKey() => ['option_values' => (string)$combo->getKey()],
            $drink->getKey() => ['option_values' => (string)$drink->menu_option_values->firstWhere('name', 'Cola')->getKey()],
            $side->getKey() => ['option_values' => [$side->menu_option_values->firstWhere('name', 'Salad')->getKey()]],
        ])
        ->call('onSave')
        ->assertHasNoErrors()
        ->assertDispatched('hideModal');

    expect(resolve(CartManager::class)->getCart()->content()->first()->options->pluck('id')->all())
        ->toBe([$mealType->getKey(), $drink->getKey(), $side->getKey()]);
});

it('still requires the combo groups when combo is chosen', function(): void {
    ['menu' => $menu, 'mealType' => $mealType, 'combo' => $combo, 'drink' => $drink, 'side' => $side] = createSubOrComboMenu();

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey()])
        ->set('quantity', $menu->minimum_qty)
        ->set('menuOptions', [
            $mealType->getKey() => ['option_values' => (string)$combo->getKey()],
        ])
        ->call('onSave')
        ->assertHasErrors(['menuOptions.'.$drink->getKey(), 'menuOptions.'.$side->getKey()])
        ->assertNotDispatched('hideModal');
});

it('drops choices sent for hidden combo groups from a sub only item', function(): void {
    ['menu' => $menu, 'mealType' => $mealType, 'subOnly' => $subOnly, 'drink' => $drink] = createSubOrComboMenu();

    Livewire::test(CartItemModal::class, ['menuId' => $menu->getKey()])
        ->set('quantity', 1)
        ->set('menuOptions', [
            $mealType->getKey() => ['option_values' => (string)$subOnly->getKey()],
            $drink->getKey() => ['option_values' => (string)$drink->menu_option_values->firstWhere('name', 'Cola')->getKey()],
        ])
        ->call('onSave')
        ->assertHasNoErrors()
        ->assertDispatched('hideModal');

    $cartItem = resolve(CartManager::class)->getCart()->content()->first();

    expect($cartItem->options->pluck('id')->all())->toBe([$mealType->getKey()])
        ->and($cartItem->subtotal())->toBe(8.0);
});
