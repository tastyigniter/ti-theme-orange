<?php

declare(strict_types=1);

namespace Igniter\Orange\Livewire\Features;

use Igniter\Flame\Flash\Message;
use Illuminate\Validation\ValidationException;
use Livewire\ComponentHook;
use Livewire\Features\SupportRedirects\Redirector;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use stdClass;

final class SupportFlashMessages extends ComponentHook
{
    public function exception($e, $stopPropagation): void
    {
        if (!config('app.debug') && !$e instanceof ValidationException) {
            flash()->error($e->getMessage())->important();
            $stopPropagation();
        }
    }

    public function dehydrate($context): void
    {
        if (!app(HandleRequests::class)->isLivewireRequest()) {
            return;
        }

        // A redirect shows the messages on the next page, so leave them in the session for it:
        // a returned redirect, or $this->redirect(), which keeps the URL in the component's store
        // until Livewire's own redirect hook turns it into the redirect effect
        if (isset($context->effects['redirect'])
            || (isset($context->effects['returns']) && $this->hasRedirector($context->effects['returns']))
            || ($this->component && $this->storeGet('redirect'))
        ) {
            return;
        }

        $messages = app('flash')->all();

        if ($messages->isNotEmpty()) {
            $this->component->dispatch('flashMessageAdded', $messages->map(fn(Message $message): stdClass => (object)$message->toArray())->all());
        }
    }

    protected function hasRedirector(array $returns): bool
    {
        return collect($returns)->filter(fn($return): bool => $return instanceof Redirector)->isNotEmpty();
    }
}
