<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\View;

use Igniter\Cart\Models\Category;

it('marks menu categories as collapsible regions, not tabs', function(): void {
    $category = Category::factory()->create(['name' => 'Starters', 'description' => '']);

    $html = view('igniter-orange::includes.menu.grouped', [
        'groupedMenuItems' => [$category->getKey() => []],
        'menuListCategories' => [$category->getKey() => $category],
        'collapseCategoriesAfter' => 5,
        'showThumb' => false,
        'categoryThumbWidth' => 100,
        'categoryThumbHeight' => 100,
    ])->render();

    expect($html)->not->toContain('role="tab"')
        ->not->toContain('role="tabpanel"')
        ->toContain('role="region" aria-labelledby="category-starters-title"')
        ->toContain('id="category-starters-title"')
        ->toContain('aria-controls="category-starters-collapse"')
        ->toContain('aria-expanded="true"');
});
