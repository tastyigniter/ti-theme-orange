/*
 * Custom event that unifies document.ready with livewire:init
 *
 * app.render(function() { })
 * document.addEventListener('render', function() { })
 */
;(function () {
    "use strict";

    app.requestTimeout = 150

    const triggerRender = () => document.dispatchEvent(new CustomEvent('render'))

    const triggerRequestEvent = (name, detail) => window.dispatchEvent(new CustomEvent(name, {detail}))

    document.addEventListener('livewire:init', () => {
        setTimeout(triggerRender, app.requestTimeout)

        Livewire.hook('request', ({uri, options, payload, respond, succeed, fail}) => {
            triggerRequestEvent('ajaxBeforeSend', {uri, options, payload})

            respond(({status, response}) => {
                setTimeout(() => {
                    triggerRender()
                    triggerRequestEvent('ajaxAlways', {status, response})
                }, app.requestTimeout)
            })
            succeed(({status, json}) => {
                setTimeout(() => {
                    triggerRequestEvent('ajaxDone', {status, json})
                }, app.requestTimeout)
            })
            fail(({status, content, preventDefault}) => {
                setTimeout(() => {
                    triggerRequestEvent('ajaxFail', {status, content, preventDefault})
                }, app.requestTimeout)
            })
        })
    })

    app.render = function (callback) {
        document.addEventListener('render', callback)
    }

    const onReady = (callback) => {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback)
        } else {
            callback()
        }
    }

    // CURRENCY HELPER FUNCTION DEFINITION
    // ============================
    onReady(() => {
        if (app) {
            app.currencyFormat = function (amount) {
                if (!app.currency) throw 'Currency values not defined in app scope';

                return currency(amount, {
                    decimal: app.currency.decimal_sign,
                    precision: app.currency.decimal_precision,
                    separator: app.currency.thousand_sign,
                    symbol: app.currency.symbol,
                    pattern: app.currency.symbol_position ? '#!' : '!#',
                }).format();
            };
        }
    })

    // Geolocate user position
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-control="user-position"]')
        if (!button) return

        button.classList.add('disabled')
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition((position) => {
                Livewire.dispatch('userPositionUpdated', {
                    position: [position.coords.latitude, position.coords.longitude], updateMap: true
                })
            }, (error) => {
                button.classList.remove('disabled')
                Swal.fire({class: 'danger', text: `ERROR(${error.code}): ${error.message}`})
            }, {
                enableHighAccuracy: true, maximumAge: 30000, timeout: 10000
            });
        } else {
            Swal.fire("Geolocation is not supported by your browser.");
        }
    })

    // Show selected menu item modal
    window.OrangeShowSelectedMenuItemModal = () => {
        return {
            init() {
                this.$nextTick(() => {
                    setTimeout(() => {
                        this.$refs['selectedMenuItemTrigger'].click();

                        const urlObj = new URL(window.location.href.toString());
                        urlObj.searchParams.delete('menuId');
                        history.replaceState({}, '', urlObj.toString());
                    }, 300)
                })
            }
        }
    };
})();
