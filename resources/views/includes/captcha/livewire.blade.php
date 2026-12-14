{{-- The reCAPTCHA checkbox of a form using the UsesCaptcha trait. --}}
@if ($useCaptcha)
    <div class="form-group">
        <div
            wire:ignore
            data-captcha
            x-data="{
                widget: null,
                render() {
                    if (!window.grecaptcha || !window.grecaptcha.render) {
                        return setTimeout(() => this.render(), 200)
                    }
                    this.widget = window.grecaptcha.render(this.$refs.widget, {
                        sitekey: @js($this->captchaSiteKey()),
                        callback: (token) => $wire.set('captchaResponse', token, false),
                        'expired-callback': () => $wire.set('captchaResponse', '', false),
                    })
                },
            }"
            x-init="render()"
            x-on:captcha-reset.window="if ($event.detail.id === $wire.id && widget !== null) { window.grecaptcha.reset(widget) }"
        >
            <div x-ref="widget"></div>
        </div>
        <x-igniter-orange::forms.error field="captchaResponse" class="text-danger"/>
        <script
            type="text/javascript"
            src="https://www.google.com/recaptcha/api.js?render=explicit&hl={{ urlencode($this->captchaLang()) }}"
            async defer
        ></script>
    </div>
@endif
