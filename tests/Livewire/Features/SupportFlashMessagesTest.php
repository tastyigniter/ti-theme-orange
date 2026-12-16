<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Livewire\Features;

use Exception;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Exception\FlashException;
use Igniter\Orange\Livewire\Features\SupportFlashMessages;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportRedirects\Redirector;
use Livewire\Mechanisms\HandleComponents\ComponentContext;
use RuntimeException;

use function Livewire\store;

it('handles exception and stops propagation when not in debug mode', function(): void {
    config()->set('app.debug', false);
    $component = new SupportFlashMessages;

    $stopPropagation = fn(): true => true;

    $e = new Exception('Test exception');
    $component->exception($e, $stopPropagation);

    expect(flash()->messages())->toHaveCount(1);
});

it('shows the message of an application error as a toast, also in debug mode', function(string $class): void {
    config()->set('app.debug', true);
    $stopped = false;

    (new SupportFlashMessages)->exception(new $class('This location is closed'), function() use (&$stopped): void {
        $stopped = true;
    });

    expect($stopped)->toBeTrue()
        ->and(flash()->messages()->first())
        ->level->toBe('danger')
        ->message->toBe('This location is closed');
})->with([ApplicationException::class, FlashException::class]);

it('leaves other errors to the debug page in debug mode', function(): void {
    config()->set('app.debug', true);
    $stopped = false;

    (new SupportFlashMessages)->exception(new Exception('SQLSTATE[42S02] table missing'), function() use (&$stopped): void {
        $stopped = true;
    });

    expect($stopped)->toBeFalse()
        ->and(flash()->messages())->toBeEmpty();
});

it('shows a generic message instead of the message of any other error outside debug mode', function(): void {
    config()->set('app.debug', false);
    $stopped = false;

    (new SupportFlashMessages)->exception(new Exception('SQLSTATE[42S02] table missing'), function() use (&$stopped): void {
        $stopped = true;
    });

    expect($stopped)->toBeTrue()
        ->and(flash()->messages()->first())
        ->level->toBe('danger')
        ->message->toBe(lang('igniter.orange::default.alert_error_generic'));
});

it('leaves validation errors to the form', function(): void {
    config()->set('app.debug', false);
    $stopped = false;

    (new SupportFlashMessages)->exception(ValidationException::withMessages(['email' => 'Required']), function() use (&$stopped): void {
        $stopped = true;
    });

    expect($stopped)->toBeFalse()
        ->and(flash()->messages())->toBeEmpty();
});

it('does not dispatch flash messages event on dehydrate when not a livewire request', function(): void {
    $component = new SupportFlashMessages;

    $context = [];
    $result = $component->dehydrate($context);

    expect($result)->toBeNull();
});

it('does not dispatch flash messages event on livewire request redirect', function(): void {
    request()->headers->set('X-Livewire', 'true');

    $component = new SupportFlashMessages;

    $context = new ComponentContext(null, false);
    $context->effects = [
        'returns' => [
            new Redirector(resolve('url')),
        ],
    ];
    $result = $component->dehydrate($context);

    expect($result)->toBeNull();
});

it('dispatches flash messages on dehydrate', function(): void {
    request()->headers->set('X-Livewire', 'true');

    $component = new SupportFlashMessages;
    $component->setComponent(new class
    {
        public function dispatch($event, $messages): void
        {
            expect($event)->toBe('flashMessageAdded')
                ->and($messages)->toHaveCount(1);
        }
    });

    flash()->error('Test error message');

    $context = [];
    $component->dehydrate($context);
});

it('keeps flash messages for the next page when the component redirects', function(): void {
    request()->headers->set('X-Livewire', 'true');

    $component = new SupportFlashMessages;
    $component->setComponent(new class
    {
        public function dispatch($event, $messages): never
        {
            throw new RuntimeException('The messages were sent to the page being left');
        }
    });

    flash()->success('Order added to your cart');

    // What $this->redirect() leaves on the component context
    $context = new ComponentContext(null, false);
    $context->effects = ['redirect' => 'http://localhost/menus'];
    $component->dehydrate($context);

    expect(flash()->messages()->pluck('message')->all())->toBe(['Order added to your cart']);
});

it('keeps flash messages for the next page when the component called redirect()', function(): void {
    request()->headers->set('X-Livewire', 'true');

    $component = new SupportFlashMessages;
    $component->setComponent($livewire = new class
    {
        public function dispatch($event, $messages): never
        {
            throw new RuntimeException('The messages were sent to the page being left');
        }
    });

    flash()->success('Order added to your cart');

    // $this->redirect() keeps the URL in the component's store before Livewire adds the redirect effect
    store($livewire)->set('redirect', 'http://localhost/menus');
    $component->dehydrate(new ComponentContext(null, false));

    expect(flash()->messages()->pluck('message')->all())->toBe(['Order added to your cart']);
});
