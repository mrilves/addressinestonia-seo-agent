(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-aisea-copy]');
        if (!button) {
            return;
        }

        const selector = button.getAttribute('data-aisea-copy');
        const target = document.querySelector(selector);

        if (!target) {
            return;
        }

        const text = target.textContent || '';
        navigator.clipboard.writeText(text.trim()).catch(function () {
            // Clipboard may be unavailable in some admin contexts.
        });
    });
})();
