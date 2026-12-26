<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests;

use Igniter\Flame\Translation\Models\Translation;
use Igniter\Orange\Livewire\Login;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

it('keeps a translation with quotes inside its attribute', function(): void {
    // Saved, not set on the translator: core reloads the translations on every request
    Translation::create([
        'locale' => 'en',
        'namespace' => 'igniter.user',
        'group' => 'default',
        'item' => 'settings.label_email',
        'text' => 'Email" autofocus onfocus="alert(1)',
    ]);

    expect(Livewire::test(Login::class)->html())
        ->not->toContain('onfocus="alert(1)')
        ->toContain('placeholder="Email&quot; autofocus onfocus=&quot;alert(1)"');
});

it('never prints translations unescaped inside an attribute', function(): void {
    $offenders = collect(File::allFiles(__DIR__.'/../resources/views'))
        ->filter(fn($file): bool => preg_match('/=("[^"<>]*|\'[^\'<>]*)@lang\(/', $file->getContents()) === 1)
        ->map(fn($file): string => $file->getRelativePathname());

    expect($offenders->values()->all())->toBe([]);
});
