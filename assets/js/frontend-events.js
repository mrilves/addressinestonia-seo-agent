(function () {
    'use strict';

    var config = window.AISEAEventConfig || {};
    var sentPageEvents = {};
    var pendingEvents = [];
    var flushAttempts = 0;
    // Payment gateways and consent banners can take longer than one minute
    // to return control to the receipt page. Keep the non-identifying event
    // payload in memory for five minutes, then discard it if gtag never loads.
    var maxFlushAttempts = 300;

    function canSend() {
        // Use the site's existing consent-aware gtag only. Never create a new
        // tracker or bypass a consent decision.
        return typeof window.gtag === 'function';
    }

    function flushPending() {
        if (!canSend()) {
            flushAttempts += 1;
            if (flushAttempts >= maxFlushAttempts) {
                window.clearInterval(flushPending.timer);
                pendingEvents = [];
            }
            return;
        }

        while (pendingEvents.length > 0) {
            var queued = pendingEvents.shift();
            window.gtag('event', queued.name, queued.params || {});
        }

        window.clearInterval(flushPending.timer);
    }

    function send(name, params) {
        if (canSend()) {
            window.gtag('event', name, params || {});
            return;
        }

        // Consent may load gtag after the page and click handlers have loaded.
        // Keep only the small, non-identifying event payload in memory until
        // gtag becomes available; never persist it or collect form values.
        pendingEvents.push({
            name: name,
            params: params || {}
        });

        if (!flushPending.timer) {
            flushPending.timer = window.setInterval(flushPending, 1000);
        }
    }

    function normalizedPath(value) {
        return String(value || '').replace(/\/$/, '') || '/';
    }

    function normalizedSelector(value) {
        // WordPress may escape quotes when a selector is saved through the
        // admin settings form. Remove only backslashes immediately before
        // selector quotes so normal CSS selectors remain unchanged.
        return String(value || '').replace(/\\+(?=["'])/g, '');
    }

    function pathMatches(prefix) {
        var current = normalizedPath(window.location.pathname);
        var target = normalizedPath(prefix);

        return target !== '/' && (current === target || current.indexOf(target + '/') === 0);
    }

    function sendOnce(name, params) {
        if (sentPageEvents[name]) {
            return;
        }

        sentPageEvents[name] = true;
        send(name, params);
    }

    function safeSelector(value) {
        var selector = normalizedSelector(value);
        if (!selector) {
            return '';
        }

        try {
            document.querySelector(selector);
            return selector;
        } catch (error) {
            return '';
        }
    }

    function combineSelectors(configured, fallback) {
        var selectors = [];
        var configuredSelector = safeSelector(configured);
        if (configuredSelector) {
            selectors.push(configuredSelector);
        }

        (fallback || []).forEach(function (candidate) {
            var selector = safeSelector(candidate);
            if (selector && selectors.indexOf(selector) === -1) {
                selectors.push(selector);
            }
        });

        return selectors.join(', ');
    }

    function bindClick(selector, eventName, oncePerPage) {
        selector = safeSelector(selector);
        if (!selector) {
            return;
        }

        // Capture the interaction before theme widgets, Elementor, or native
        // mailto/tel navigation can stop propagation.
        document.addEventListener('click', function (event) {
            var target = null;
            try {
                target = event.target && event.target.closest ? event.target.closest(selector) : null;
            } catch (error) {
                return;
            }

            if (!target) {
                return;
            }

            if (oncePerPage) {
                sendOnce(eventName, {
                    page_path: window.location.pathname
                });
                return;
            }

            if (target.getAttribute('data-aisea-event-tracked') === eventName) {
                return;
            }

            target.setAttribute('data-aisea-event-tracked', eventName);
            send(eventName, {
                page_path: window.location.pathname
            });
        }, true);
    }

    function bindFormSubmit(selector) {
        selector = safeSelector(selector);
        if (!selector) {
            return;
        }

        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form || !form.matches || !form.matches(selector)) {
                return;
            }

            send('contact_form_submit', {
                page_path: window.location.pathname
            });
        }, true);
    }

    function bindWooCommerceEvents() {
        if (!window.jQuery || !window.jQuery.fn || !window.jQuery(document.body).on) {
            return;
        }

        // WooCommerce emits this after an AJAX add-to-cart. It is a reliable
        // fallback when a theme replaces the visible button markup.
        window.jQuery(document.body).on('added_to_cart', function () {
            sendOnce('package_select_click', {
                page_path: window.location.pathname,
                source: 'woocommerce_added_to_cart'
            });
        });
    }

    function initialize() {
        if (config.purchase && config.purchase.transaction_id) {
            var purchase = config.purchase;
            purchase.page_path = window.location.pathname;
            sendOnce('purchase', purchase);
        }

        if (pathMatches(config.pricingPath)) {
            sendOnce('pricing_page_view', {
                page_path: window.location.pathname
            });
        }

        var packageSelector = combineSelectors(config.packageSelector, [
            '.add_to_cart_button',
            '.single_add_to_cart_button',
            'form.cart button[type="submit"]',
            'a[href*="add-to-cart"]'
        ]);
        bindClick(packageSelector, 'package_select_click', true);

        var checkoutSelector = combineSelectors('', [
            '.checkout-button',
            'a[href*="/checkout"]',
            'a[href*="checkout"]',
            'form.checkout button[type="submit"]'
        ]);
        if (pathMatches(config.checkoutPath)) {
            sendOnce('checkout_started', {
                page_path: window.location.pathname,
                source: 'checkout_page'
            });
        }
        bindClick(checkoutSelector, 'checkout_started', true);

        bindClick(combineSelectors(config.contactSelector, [
            'a[href^="mailto:"]',
            'a[href^="tel:"]',
            'a[href*="contact"]',
            'a[href*="kontakt"]'
        ]), 'contact_click', false);
        bindFormSubmit(combineSelectors(config.contactFormSelector, [
            'form.wpcf7-form',
            'form.wpforms-form',
            'form[data-aisea-contact-form]'
        ]));
        bindWooCommerceEvents();
        flushPending();
    }

    // Consent-aware analytics integrations may expose gtag after the normal
    // load event. These retries do not create a tracker or bypass consent;
    // they only flush the in-memory queue once the site's gtag exists.
    window.addEventListener('load', flushPending, false);
    document.addEventListener('visibilitychange', flushPending, false);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
}());
