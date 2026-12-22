<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests;

use Igniter\Main\Classes\ThemeManager;
use Igniter\Main\Events\ThemeGetActiveEvent;
use Igniter\Orange\ServiceProvider;
use Illuminate\Foundation\Application;
use Override;
use Spatie\GoogleFonts\GoogleFontsServiceProvider;

abstract class TestCase extends \SamPoyigi\Testbench\TestCase
{
    #[Override]
    protected function getPackageProviders($app)
    {
        $app->booted(function(Application $app): void {
            $themeManager = $app[ThemeManager::class];
            $theme = $themeManager->loadTheme(__DIR__.'/../');
            $themeManager->bootTheme($theme);
        });

        return array_merge(parent::getPackageProviders($app), [
            GoogleFontsServiceProvider::class,
            ServiceProvider::class,
        ]);
    }

    #[Override]
    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set('igniter-system.defaultTheme', 'igniter-orange');
        // The shared testbench database can hold another package's default theme row (the
        // storefront tests commit storefront-fixture), which would win over the config above.
        $app['events']->listen(ThemeGetActiveEvent::eventName(), fn(): string => 'igniter-orange');
    }
}
