<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Theme;

use Igniter\Main\Classes\Theme;
use Illuminate\Support\Facades\Facade;

it('adds the country and currency variables again on every request that runs theme.php', function(): void {
    // A long-running worker requires theme.php once per request: it must stay safe to run again.
    $theme = new Theme(dirname(__DIR__, 2), ['code' => 'igniter-orange']);

    foreach ([1, 2] as $request) {
        app()->forgetInstance('assets');
        Facade::clearResolvedInstances();

        $theme->loadThemeFile();

        expect(resolve('assets')->getJsVars())->toContain('currency');
    }
});
