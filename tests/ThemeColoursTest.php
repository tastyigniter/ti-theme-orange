<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests;

function contrastOnWhite(string $hex): float
{
    $channel = function(string $hex): float {
        $value = hexdec($hex) / 255;

        return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    };
    $hex = ltrim($hex, '#');
    $luminance = 0.2126 * $channel(substr($hex, 0, 2)) + 0.7152 * $channel(substr($hex, 2, 2)) + 0.0722 * $channel(substr($hex, 4, 2));

    return 1.05 / ($luminance + 0.05);
}

it('starts with text colours readable on white (WCAG AA)', function(string $field): void {
    $fields = require __DIR__.'/../resources/meta/fields.php';
    $colour = collect($fields['form'])->pluck('fields')->collapse()->get($field)['default'];

    expect(contrastOnWhite($colour))->toBeGreaterThanOrEqual(4.5);
})->with(['heading-color', 'color-primary', 'color-success']);

it('builds text colours readable on white (WCAG AA)', function(string $variable): void {
    $scss = file_get_contents(__DIR__.'/../resources/src/scss/helpers/_variables.scss');
    preg_match('/^\$'.$variable.': (#[0-9A-Fa-f]{6}) !default;/m', $scss, $matches);

    expect(contrastOnWhite($matches[1]))->toBeGreaterThanOrEqual(4.5);
})->with(['primary', 'success']);
