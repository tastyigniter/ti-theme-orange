<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests;

use Igniter\Orange\Livewire\Login;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Livewire\Livewire;

it('keeps a translation with quotes inside its attribute', function(): void {
    Lang::setLoaded(['igniter.user' => ['default' => ['en' => [
        'settings' => ['label_email' => 'Email" autofocus onfocus="alert(1)'],
    ]]]]);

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
