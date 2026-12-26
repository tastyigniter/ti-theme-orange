;(function () {
    "use strict";

    const cookieName = 'complianceCookie',
        cookieValue = 'on',
        cookieDuration = 30

    const init = () => {
        const el = document.querySelector('[data-control="cookie-banner"]')
        if (!el) return

        const btn = el.querySelector('#eu-cookie-action')

        if (parseInt(el.dataset.active, 10) === 1) {
            if (checkCookie(cookieName) !== cookieValue) {
                fadeIn(el)
            }
        } else {
            eraseCookie(cookieName);
        }

        btn?.addEventListener('click', () => {
            createCookie(cookieName, cookieValue, cookieDuration);
            fadeOut(el)
        })
    }

    function fadeIn(el) {
        el.style.opacity = 0
        el.style.display = 'block'
        el.animate([{opacity: 0}, {opacity: 1}], {duration: 400}).onfinish = () => el.style.opacity = ''
    }

    function fadeOut(el) {
        el.animate([{opacity: 1}, {opacity: 0}], {duration: 400}).onfinish = () => el.style.display = 'none'
    }

    function createCookie(name, value, days) {
        let expires = ''

        if (days) {
            const date = new Date()
            date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000))
            expires = '; expires=' + date.toUTCString()
        }

        document.cookie = name + "=" + value + expires + "; path=/"
    }

    function checkCookie(name) {
        const nameEQ = name + "=",
            ca = document.cookie.split(';')

        for (let i = 0; i < ca.length; i++) {
            let c = ca[i]
            while (c.charAt(0) === ' ') c = c.substring(1, c.length)
            if (c.indexOf(nameEQ) === 0) return c.substring(nameEQ.length, c.length)
        }

        return null
    }

    function eraseCookie(name) {
        createCookie(name, "", -1);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init)
    } else {
        init()
    }
})();
