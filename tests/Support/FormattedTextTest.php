<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Support;

use Igniter\Cart\Models\Menu;
use Igniter\Orange\Data\MenuItemData;
use Igniter\Orange\Support\FormattedText;

it('keeps basic formatting and escapes the rest', function(?string $text, string $expected): void {
    expect(FormattedText::toHtml($text))->toBe($expected);
})->with([
    'nothing' => [null, ''],
    'plain text' => ['Fish & chips', 'Fish &amp; chips'],
    'typed entities' => ['Fish &amp; chips', 'Fish &amp; chips'],
    'line breaks' => ["One\nTwo", "One<br />\nTwo"],
    'basic tags' => ['<b>a</b> <strong>b</strong> <I>c</I> <em>d</em> <u>e</u><br/>f<br>g', '<b>a</b> <strong>b</strong> <i>c</i> <em>d</em> <u>e</u><br>f<br>g'],
    'attributes' => ['<b class="x" onclick="y">a</b>', '<b>a</b>'],
    'attributes over lines' => ["<b\nonclick=y>a</b>", '<b>a</b>'],
    'other tags' => ['<img src=x onerror=y><a href="z">a</a>', '&lt;img src=x onerror=y&gt;&lt;a href=&quot;z&quot;&gt;a&lt;/a&gt;'],
    'similar tag names' => ['<body onload=y><base href=z><b-x>', '&lt;body onload=y&gt;&lt;base href=z&gt;&lt;b-x&gt;'],
    'tag inside a tag' => ['<b <img src=x onerror=y>>', '&lt;b &lt;img src=x onerror=y&gt;&gt;'],
    'unclosed tags' => ['<b><i>a', '<b><i>a</i></b>'],
    'crossed tags' => ['<b><i>a</b>b</i>', '<b><i>a</i></b>b'],
    'unopened tags' => ['a</b></p>', 'a&lt;/p&gt;'],
]);

it('escapes menu item descriptions', function(): void {
    $menu = Menu::factory()->create(['menu_description' => '<b>Hot</b><img src=x onerror=y>']);

    expect((new MenuItemData($menu))->description)->toBe('<b>Hot</b>&lt;img src=x onerror=y&gt;');
});

it('formats category and payment descriptions in the views', function(): void {
    $views = dirname(__DIR__, 2).'/resources/views/';

    expect(file_get_contents($views.'includes/menu/grouped.blade.php'))->toContain('FormattedText::toHtml($menuCategory->description)')
        ->and(file_get_contents($views.'includes/checkout/field-payments.blade.php'))->toContain('FormattedText::toHtml($paymentMethod->description)');
});

it('escapes menu titles in the navigation', function(string $view): void {
    $title = '<img src=x onerror=y>';
    $item = (object)[
        'code' => 'item', 'title' => $title, 'url' => '#', 'extraAttributes' => '', 'isActive' => false, 'isChildActive' => false,
    ];
    $parent = clone $item;
    $item->items = [];
    $parent->items = [$item];

    expect(view('igniter-orange::includes.navs.'.$view, ['menuItems' => [$parent]])->render())
        ->toContain('&lt;img src=x onerror=y&gt;')
        ->not->toContain('<img');
})->with(['main-menu', 'footer-menu', 'pages-menu']);
