<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\View;

use Symfony\Component\Finder\Finder;

it('gives every icon-only button an accessible name', function(): void {
    $unnamed = [];
    foreach (Finder::create()->files()->in(__DIR__.'/../../resources/views')->name('*.blade.php') as $file) {
        // A button whose content is nothing but icons (or nothing) needs an aria-label
        preg_match_all('/<button\b([^>]*)>((?:\s|<i\b[^>]*>\s*<\/i>)*)<\/button>/s', $file->getContents(), $matches, PREG_SET_ORDER);
        foreach ($matches as [$button, $attributes]) {
            // Hidden triggers are never announced
            if (!preg_match('/\baria-label(ledby)?=|\btitle=|\bdata-bs-dismiss=|class="d-none"/', $attributes)) {
                $unnamed[] = $file->getRelativePathname().': '.preg_replace('/\s+/', ' ', trim(substr($button, 0, 120)));
            }
        }
    }

    expect($unnamed)->toBe([]);
});
