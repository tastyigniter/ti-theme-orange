;(function () {
    "use strict";

    const instances = new WeakMap()

    const parseJson = (value) => {
        if (typeof value !== 'string' || !/^(?:\{[\w\W]*\}|\[[\w\W]*\])$/.test(value)) return value

        try {
            return JSON.parse(value)
        } catch (e) {
            return value
        }
    }

    class OrangeModal {
        constructor(element, options) {
            this.el = element
            this.options = options || {}

            this.init()
        }

        init() {
            document.addEventListener('click', (event) => {
                const button = event.target.closest(this.options.toggleSelector)
                if (button) this.show(button)
            })

            this.el.addEventListener('hide.bs.modal', (event) => this.onModalHidden(event))
            this.el.addEventListener('shown.bs.modal', (event) => this.onModalShown(event))

            Livewire.on('hideModal', () => {
                bootstrap.Modal.getOrCreateInstance(this.el).hide()
            })
        }

        show(button) {
            this.options.component = button.dataset.component;
            this.options.params = parseJson(button.dataset.arguments);

            bootstrap.Modal.getOrCreateInstance(this.el).show();
        }

        onModalHidden(event) {
            Livewire.dispatch('resetModal')
        }

        onModalShown(event) {
            Livewire.dispatch('showModal', {
                component: this.options.component,
                arguments: this.options.params,
            })
        }
    }

    OrangeModal.DEFAULTS = {
        toggleSelector: '[data-toggle="orange-modal"]',
    }

    ;['livewire:initialized', 'livewire:navigated'].forEach(function (eventName) {
        document.addEventListener(eventName, () => {
            const el = document.getElementById('orange-modal')
            if (!el || instances.has(el)) return

            const options = Object.assign({}, OrangeModal.DEFAULTS)
            if (el.dataset.toggleSelector) options.toggleSelector = el.dataset.toggleSelector

            instances.set(el, new OrangeModal(el, options))
        }, {once: true});
    });
})();
