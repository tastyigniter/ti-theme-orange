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

    class Booking {
        constructor(element, options) {
            this.el = element
            this.options = options || {}
            this.datePicker = this.el.querySelector('[data-control="datepicker"]')
            this.datePickerValue = null
            this.dataLocker = null

            this.init()
        }

        init() {
            if (this.datePicker)
                this.initDatePicker();
        }

        initDatePicker() {
            this.datePickerValue = parseValue(this.datePicker.dataset.startDate);

            const options = Object.assign({
                static: true,
                mode: 'single',
                dateFormat: 'Y-m-d',
                icons: {
                    time: "fa fa-clock-o",
                    date: "fa fa-calendar",
                    up: "fa fa-arrow-up",
                    down: "fa fa-arrow-down"
                },
                todayHighlight: true,
                onChange: (selectedDates, dateStr) => this.onSelectDatePicker(selectedDates, dateStr),
                onDayCreate: (dObj, dStr, fp, dayElem) => this.onDayCreate(dayElem)
            }, parseData(this.el))

            flatpickr(this.datePicker, options);

            const next = this.datePicker.nextElementSibling
            this.dataLocker = next && next.matches('input') ? next : null
        }

        // A day that cannot be booked is drawn faded: say so to assistive technology too.
        onDayCreate(dayElem) {
            if (dayElem.classList.contains('flatpickr-disabled'))
                dayElem.setAttribute('aria-disabled', 'true')
        }

        onSelectDatePicker(selectedDates, dateStr) {
            this.datePickerValue = dateStr;
            if (this.dataLocker) this.dataLocker.value = dateStr;
        }
    }

    Booking.DEFAULTS = {}

    app.render(function () {
        document.querySelectorAll('[data-control="booking"]').forEach((el) => {
            if (instances.has(el)) return

            instances.set(el, new Booking(el, Object.assign({}, Booking.DEFAULTS, parseData(el))))
        })
    })
})();
