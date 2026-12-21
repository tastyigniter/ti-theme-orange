<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\View\Components;

use Igniter\Cart\Models\Category;
use Igniter\Local\Facades\Location;
use Igniter\Local\Models\Location as LocationModel;
use Igniter\Main\Traits\ConfigurableComponent;
use Igniter\Main\Traits\UsesPage;
use Igniter\Orange\View\Components\CategoryList;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

it('initializes category list component correctly', function(): void {
    $component = new CategoryList('local.menus', true, false);

    expect(class_uses_recursive($component))->toContain(ConfigurableComponent::class, UsesPage::class)
        ->and($component->menusPage)->toBe('local.menus')
        ->and($component->hideEmpty)->toBeTrue()
        ->and($component->useLinkAnchor)->toBeFalse();
});

it('returns correct component meta', function(): void {
    $meta = CategoryList::componentMeta();

    expect($meta['code'])->toBe('igniter-orange::category-list')
        ->and($meta['name'])->toBe('igniter.orange::default.component_category_list_title')
        ->and($meta['description'])->toBe('igniter.orange::default.component_category_list_desc');
});

it('defines properties correctly', function(): void {
    $component = new CategoryList;
    $properties = $component->defineProperties();

    expect($properties['menusPage']['label'])->toBe('Page to redirect to when a category is clicked.')
        ->and($properties['menusPage']['type'])->toBe('select')
        ->and($properties['menusPage']['validationRule'])->toBe('required|regex:/^[a-z0-9\-_\.]+$/i')
        ->and($properties['hideEmpty']['label'])->toBe('Hide empty categories with no menu items')
        ->and($properties['hideEmpty']['type'])->toBe('switch')
        ->and($properties['hideEmpty']['validationRule'])->toBe('required|boolean')
        ->and($properties['useLinkAnchor']['label'])->toBe('Use link anchor for category links')
        ->and($properties['useLinkAnchor']['type'])->toBe('switch')
        ->and($properties['useLinkAnchor']['validationRule'])->toBe('required|boolean');
});

it('loads categories correctly', function(): void {
    $categories = Category::factory()->count(5)->create(['status' => true]);
    $route = new Route('GET', 'test', []);
    $route->bind(request());
    $route->setParameter('category', 'test-category');

    request()->setRouteResolver(fn(): Route => $route);
    Location::shouldReceive('current')->andReturn(LocationModel::factory()->create());

    $component = new CategoryList;
    $loadedCategories = $component->render()['categories'];

    expect($loadedCategories->pluck('name')->all())->toContain(...$categories->pluck('name')->all());
});

it('finds selected category correctly', function(): void {
    $category = Category::factory()->create(['status' => true, 'permalink_slug' => 'test-category']);
    $route = new Route('GET', 'test', []);
    $route->bind(request());
    $route->setParameter('category', 'test-category');

    request()->setRouteResolver(fn(): Route => $route);
    Location::shouldReceive('current')->andReturn(LocationModel::factory()->create());

    $component = new CategoryList;
    $component->render();

    $selectedCategory = $component->render()['selectedCategory'];

    expect($selectedCategory->name)->toBe($category->name);
});

it('returns null when no category is selected', function(): void {
    $route = new Route('GET', 'test', []);
    $route->bind(request());
    $route->setParameter('category', '');

    request()->setRouteResolver(fn(): Route => $route);

    $component = new CategoryList;
    $selectedCategory = $component->render()['selectedCategory'];

    expect($selectedCategory)->toBeNull();
});

/** Starts a new request for the menus page, as a long-running worker such as Octane serves it. */
function requestMenusPage(string $categorySlug = ''): void
{
    $request = Request::create('/local/menus/'.$categorySlug);
    $route = new Route('GET', 'local/menus/{category?}', []);
    $route->bind($request);
    $route->setParameter('category', $categorySlug);
    $request->setRouteResolver(fn(): Route => $route);

    app()->instance('request', $request);
}

it("lists each request's location's own categories", function(): void {
    $firstLocation = LocationModel::factory()->create();
    $secondLocation = LocationModel::factory()->create();
    $firstCategory = Category::factory()->create(['status' => true]);
    $firstCategory->locations()->attach($firstLocation);
    $secondCategory = Category::factory()->create(['status' => true]);
    $secondCategory->locations()->attach($secondLocation);

    requestMenusPage();
    Location::setModel($firstLocation);
    $categories = (new CategoryList)->render()['categories'];
    expect($categories->modelKeys())->toContain($firstCategory->getKey())->not->toContain($secondCategory->getKey());

    requestMenusPage();
    Location::setModel($secondLocation);
    $categories = (new CategoryList)->render()['categories'];
    expect($categories->modelKeys())->toContain($secondCategory->getKey())->not->toContain($firstCategory->getKey());
});

it("selects each request's own category", function(): void {
    $firstCategory = Category::factory()->create(['status' => true, 'permalink_slug' => 'first-category']);
    $secondCategory = Category::factory()->create(['status' => true, 'permalink_slug' => 'second-category']);

    requestMenusPage('first-category');
    expect((new CategoryList)->render()['selectedCategory']->getKey())->toBe($firstCategory->getKey());

    requestMenusPage('second-category');
    expect((new CategoryList)->render()['selectedCategory']->getKey())->toBe($secondCategory->getKey());
});
