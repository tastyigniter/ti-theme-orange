/*
 * Checkout form
 *
 * Before the order is confirmed, a cancelable CustomEvent 'ti:checkout.submit' (bubbles, detail: {form})
 * is dispatched on the checkout form. Payment scripts call preventDefault() to take over, then remove
 * their listener and call form.requestSubmit() to resume.
 */
;(function () {
    "use strict"

    const instances = new WeakMap()

    // Reads data-* attributes, converting values the way jQuery's .data() did.
    const parseValue = (value) => {
        if (value === 'true') return true
        if (value === 'false') return false
        if (value === 'null') return null
        if (value !== '' && String(+value) === value) return +value
        if (/^(?:\{[\w\W]*\}|\[[\w\W]*\])$/.test(value)) {
            try {
                return JSON.parse(value)
            } catch (e) {
            }
        }

        return value
    }

    const parseData = (el) => Object.fromEntries(
        Object.entries(el.dataset).map(([key, value]) => [key, parseValue(value)])
    )

    class OrangeCheckout {
        constructor(element, options) {
            this.el = element
            this.options = options || {}
            this.paymentInputSelector = 'input[name="'+this.options.paymentInputName+'"]'
            this.skipValidation = false

            this.init()
        }

        get form() {
            return document.querySelector(this.options.formSelector)
        }

        get checkoutBtn() {
            return document.querySelector(this.options.buttonSelector)
        }

        init() {
            document.addEventListener('click', (event) => {
                const el = event.target.closest('[data-checkout-control]')
                if (el) this.onControlClick(el, event)
            })

            document.addEventListener('change', (event) => {
                const el = event.target.closest('[data-checkout-control=payment]')
                if (el) this.choosePayment(el)
            })

            document.addEventListener('submit', (event) => {
                if (event.target.matches(this.options.formSelector)) this.onSubmitCheckoutForm(event)
            })

            Livewire.on('checkout::validated', () => {
                this.completeCheckout();
            })

            Livewire.hook('morph.updating', ({el, skip}) => {
                if (this.skipValidation
                    && (el.dataset?.toggle === 'payments' || el.matches?.(this.options.buttonSelector))) {
                    skip()
                }
            })
        }

        selectedPaymentInput() {
            return this.el.querySelector(this.paymentInputSelector+':checked')
        }

        completeCheckout() {
            const form = this.form,
                event = new CustomEvent('ti:checkout.submit', {
                    bubbles: true,
                    cancelable: true,
                    detail: {form},
                })

            if (form && !form.dispatchEvent(event)) {
                return false;
            }

            Livewire.dispatch(this.options.confirmEvent);
        }

        choosePayment(el) {
            const paymentContainer = el.closest('[data-checkout-payment]'),
                paymentInput = paymentContainer?.querySelector(this.paymentInputSelector)

            if (!paymentInput || paymentInput.readOnly)
                return

            document.querySelectorAll(this.paymentInputSelector).forEach((input) => input.readOnly = true)
            Livewire.dispatch(this.options.choosePaymentEvent, {code: paymentInput.dataset.paymentCode});
        }

        deletePaymentProfile(el) {
            Livewire.dispatch(this.options.deletePaymentProfileEvent, {code: el.dataset.paymentCode});
        }

        setPaymentFieldsComponentProperties() {
            const paymentContainer = this.el.querySelector('[data-checkout-payment].selected'),
                checkoutComponentId = this.el.closest('[wire\\:id]')?.getAttribute('wire:id'),
                paymentFields = {};

            let checkoutComponent

            // Get all hidden input values and store in a key value array
            paymentContainer?.querySelectorAll('input, select').forEach((input) => {
                const name = input.getAttribute('name') || '',
                    type = input.getAttribute('type');

                if (!name.length || name.startsWith('fields.')) return;

                if (['radio', 'checkbox'].indexOf(type) !== -1 && !input.checked) return;

                paymentFields[name] = input.value;
            });

            if ((checkoutComponent = Livewire.find(checkoutComponentId)) && Object.keys(paymentFields).length) {
                checkoutComponent.$set('fields.payment_fields', paymentFields, false)
            }
        }

        // EVENT HANDLERS
        // ============================

        onControlClick(el, event) {
            const control = el.dataset.checkoutControl

            if (control === 'payment-label') {
                this.choosePayment(el)
            } else if (control === 'delete-payment-profile') {
                this.deletePaymentProfile(el, event)
            }
        }

        onSubmitCheckoutForm(event) {
            const selectedPaymentMethod = this.selectedPaymentInput()

            event.preventDefault();

            this.setPaymentFieldsComponentProperties()

            if (!this.skipValidation && selectedPaymentMethod && selectedPaymentMethod.dataset.preValidateCheckout === 'true') {
                this.skipValidation = true
                Livewire.dispatch(this.options.validateEvent);
                return false;
            }

            this.completeCheckout();
        }
    }

    OrangeCheckout.DEFAULTS = {
        alias: 'checkout',
        wireId: undefined,
        formSelector: '#checkout-form',
        buttonSelector: '[data-checkout-control="submit"]',
        paymentInputName: 'payment',
        confirmEvent: undefined,
        validateEvent: undefined,
        choosePaymentEvent: undefined,
        deletePaymentProfileEvent: undefined,
    }

    app.render(function () {
        document.querySelectorAll('[data-control="checkout"]').forEach((el) => {
            if (instances.has(el)) return

            instances.set(el, new OrangeCheckout(el, Object.assign({}, OrangeCheckout.DEFAULTS, parseData(el))))
        })
    })
})();
