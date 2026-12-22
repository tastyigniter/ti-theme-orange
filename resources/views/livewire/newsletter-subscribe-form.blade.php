<div>
    @unless($message)
        <x-igniter-orange::forms.form
            id="subscribeForm"
            class="subscribe-form"
            wire:submit="onSubscribe"
        >
            <div class="input-group subscribe-group">
                <label for="subscribe-email" class="visually-hidden">@lang('igniter.orange::default.newsletter.label_email')</label>
                <input
                    wire:model="email"
                    id="subscribe-email"
                    name="email"
                    type="text"
                    class="form-control rounded"
                >
                <button
                    type="submit"
                    id="subscribeButton"
                    aria-label="{{ __('igniter.orange::default.newsletter.button_subscribe') }}"
                    class="btn btn btn-light rounded ms-2"
                ><i class="fa fa-paper-plane"></i></button>
            </div>
            <x-igniter-orange::forms.error field="email" class="text-danger" />
        </x-igniter-orange::forms.form>
    @else
        <div class="alert alert-success p-0">
            {{ $message }}
        </div>
    @endunless
</div>
