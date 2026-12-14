<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests;

it('lets the storefront be zoomed', function(): void {
    $manifest = json_decode(file_get_contents(__DIR__.'/../resources/meta/assets.json'), true);
    $viewport = collect($manifest['meta'])->firstWhere('name', 'viewport');

    expect($viewport['content'])->toBe('width=device-width, initial-scale=1');
});
