;(function () {
    "use strict"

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

    app.render(function () {
        document.querySelectorAll('[data-control="country-code-picker"]').forEach((el) => {
            if (window.intlTelInputGlobals?.getInstance(el)) return

            const data = parseData(el),
                telephoneInput = document.getElementById(data.hiddenInputId),
                feedbackEl = document.createElement('div'),
                errorMessages = data.errorMessages || {},
                options = {
                    initialCountry: (app.country.iso_code_2 || '').toLowerCase(),
                    separateDialCode: true,
                    nationalMode: true,
                    utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/11.0.4/js/utils.js"
                };

            feedbackEl.className = 'text-danger'
            telephoneInput?.after(feedbackEl)

            const telephonePicker = intlTelInput(el, Object.assign(options, data));

            const onChange = () => {
                const event = new Event('telephoneChange', {bubbles: true});

                if (el.value && telephonePicker.isValidNumber()) {
                    feedbackEl.textContent = ''
                    if (telephoneInput) telephoneInput.value = telephonePicker.getNumber()
                } else {
                    const errorCode = telephonePicker.getValidationError()
                    feedbackEl.textContent = errorMessages[errorCode] || "Invalid number"
                }

                telephoneInput?.dispatchEvent(event)
            }

            el.addEventListener('keyup', onChange)
            el.addEventListener('change', onChange)
        });
    });
})();
