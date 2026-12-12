<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire;

use Exception;
use Igniter\Cart\CartItem;
use Igniter\Cart\Classes\CartManager;
use Igniter\Local\Facades\Location;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Orange\Contracts\ModalComponent;
use Igniter\Orange\Data\MenuItemData;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

final class CartItemModal extends ModalComponent
{
    use ConfigurableComponent;

    public ?int $menuId = null;

    public ?string $rowId = null;

    public ?int $quantity = null;

    public ?string $comment = null;

    public ?array $menuOptions = [];

    #[Locked]
    public float $price = 0;

    #[Locked]
    public float $total = 0;

    #[Locked]
    public ?int $minQuantity = null;

    /** Show cart menu item image in the popup */
    #[Locked]
    public bool $showThumb = true;

    /** Cart item image width */
    #[Locked]
    public int $thumbWidth = 720;

    /** Cart item image height */
    #[Locked]
    public int $thumbHeight = 300;

    /** Whether to hide zero prices on options */
    #[Locked]
    public bool $hideZeroOptionPrices = false;

    /** Limit number of item option values */
    #[Locked]
    public ?int $limitOptionsValues = 6;

    /**
     * @var CartManager
     */
    protected $cartManager;

    protected ?CartItem $cartItem = null;

    protected ?MenuItemData $menuItemData = null;

    public static function componentMeta(): array
    {
        return [
            'code' => 'igniter-orange::cart-item-modal',
            'name' => 'igniter.orange::default.component_cart_item_modal_title',
            'description' => 'igniter.orange::default.component_cart_item_modal_desc',
        ];
    }

    public function defineProperties(): array
    {
        return [
            'showThumb' => [
                'label' => 'Display menu item image in the popup',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'thumbWidth' => [
                'label' => 'Menu item image width',
                'type' => 'number',
                'validationRule' => 'nullable|required_if:showThumb,1|integer',
            ],
            'thumbHeight' => [
                'label' => 'Menu item image height',
                'type' => 'number',
                'validationRule' => 'nullable|required_if:showThumb,1|integer',
            ],
            'hideZeroOptionPrices' => [
                'label' => 'Hide zero prices on options.',
                'type' => 'switch',
                'validationRule' => 'required|boolean',
            ],
            'limitOptionsValues' => [
                'label' => 'Limit number of item option values',
                'type' => 'number',
                'validationRule' => 'nullable|integer',
            ],
        ];
    }

    public function render(): View
    {
        return view('igniter-orange::livewire.cart-item-modal', [
            'cartItem' => $this->getCartItem(),
            'menuItemData' => $this->getMenuItemData(),
        ]);
    }

    public function mount(int $menuId, ?string $rowId = null): void
    {
        $this->menuId = $menuId;
        $this->rowId = $rowId;

        $this->getCartItem();
        $this->getMenuItemData();

        $this->minQuantity = $this->menuItemData->minimumQuantity;
        $this->price = $this->cartItem->price ?? $this->menuItemData->price();
        $this->quantity = $this->cartItem->qty ?? $this->menuItemData->minimumQuantity;
        $this->comment = $this->cartItem?->comment;
    }

    public function boot(): void
    {
        $this->cartManager = resolve(CartManager::class);
    }

    public function onSave(): void
    {
        $this->validateMenuOptions();

        try {
            $cartItem = $this->cartManager->addOrUpdateCartItem([
                'menuId' => $this->menuId,
                'rowId' => $this->rowId,
                'quantity' => $this->quantity,
                'comment' => $this->comment,
                'menu_options' => $this->menuOptions,
            ]);

            $this->rowId = $cartItem->rowId;

            $this->dispatch('hideModal');
        } catch (Exception $exception) {
            throw ValidationException::withMessages(['menuOptions' => strip_tags($exception->getMessage())]);
        }
    }

    public function getLocationId()
    {
        return Location::getId();
    }

    public function getOptionQuantityTypeValue($menuOptionValueId)
    {
        $value = 0;
        if ($this->getCartItem()?->hasOptionValue($menuOptionValueId)) {
            $this->getCartItem()->options->search(function($option) use ($menuOptionValueId, &$value): void {
                $option->values->each(function($opt) use ($menuOptionValueId, &$value): void {
                    if ($opt->id == $menuOptionValueId) {
                        $value = $opt->qty;
                    }
                });
            });
        }

        return $value;
    }

    protected function validateMenuOptions(): void
    {
        $errors = [];
        $selectedOptions = collect($this->menuOptions);
        $menuOptions = $this->getMenuItemData()->getOptions();

        // Groups hidden by their "Conditional On" values are not shown, so they are not validated.
        $hiddenMenuOptionIds = $this->cartManager->getHiddenMenuOptionIds($menuOptions, $this->menuOptions ?? []);

        foreach ($menuOptions as $menuOption) {
            if (in_array($menuOption->getKey(), $hiddenMenuOptionIds)) {
                continue;
            }

            $selectedOption = $selectedOptions->get($menuOption->getKey());
            $selectedValues = array_filter((array)array_get($selectedOption, 'option_values', []));

            if (!in_array($menuOption->option->display_type, ['quantity', 'checkbox'])) {
                $selectedValues = array_filter($selectedValues, is_numeric(...));
            }

            try {
                $this->cartManager->validateMenuItemOption($menuOption, $selectedValues);
            } catch (Exception $exception) {
                $errors['menuOptions.'.$menuOption->getKey()] = strip_tags($exception->getMessage());
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    protected function getCartItem(): ?CartItem
    {
        if (!is_null($this->cartItem)) {
            return $this->cartItem;
        }

        return $this->cartItem = $this->rowId ? $this->cartManager->getCartItem($this->rowId) : null;
    }

    protected function getMenuItemData(): MenuItemData
    {
        if (!is_null($this->menuItemData)) {
            return $this->menuItemData;
        }

        return $this->menuItemData = new MenuItemData($this->cartManager->findMenuItem($this->menuId));
    }
}
