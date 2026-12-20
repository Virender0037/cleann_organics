/**
 * Cart enhancement layer (Phase G).
 *
 * Every cart mutation is first and foremost a real <form method="POST">
 * (method-spoofed for PATCH/DELETE) — see resources/views/components/
 * frontend/{product-card,cart-mini-contents}.blade.php, products/show.blade.php
 * and shopping-cart.blade.php. That means add/update/remove/clear all work
 * correctly with zero JavaScript, via a normal submit + redirect + flashed
 * session message.
 *
 * This script only upgrades two specific interactions to a no-reload
 * experience, since they'd otherwise navigate the shopper away from the
 * page they're looking at:
 *   - "Add to cart" from a product card or the product detail page.
 *   - "Remove" from the header mini-cart sidebar.
 *
 * Quantity updates, removes, and "Clear Cart" on the cart page itself are
 * deliberately left as native submits: the cart page already re-renders
 * everything the server needs to tell it via a normal reload, and
 * reproducing that whole table/summary in JS here would just be another
 * place for the pricing/stock rules to drift out of sync with the server.
 */
(function () {
    'use strict';

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    // A 419 (session expired, or the page's token went stale after signing in/out in another tab) carries the
    // session's current token: put it on the page so this and every other form on it work again.
    function applyFreshToken(token) {
        if (typeof token !== 'string' || token === '') {
            return false;
        }
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) {
            meta.setAttribute('content', token);
        }
        Array.prototype.forEach.call(document.querySelectorAll('input[name="_token"]'), function (input) {
            input.value = token;
        });
        return true;
    }

    function flashMessage(type, message) {
        if (! message) {
            return;
        }

        // Fixed on screen (not inserted at the top of the document, where a shopper scrolled down a long page — or
        // looking at the cart drawer — never saw it). textContent: the message comes from the server.
        var previous = document.querySelector('[data-cart-flash]');
        if (previous && previous.parentNode) {
            previous.parentNode.removeChild(previous);
        }

        var wrapper = document.createElement('div');
        wrapper.className = 'site-notice';
        wrapper.setAttribute('data-cart-flash', '');

        var alert = document.createElement('div');
        alert.className = 'alert alert-' + (type === 'error' ? 'danger' : 'success') + ' alert-dismissible fade show';
        alert.setAttribute('role', type === 'error' ? 'alert' : 'status');
        alert.appendChild(document.createTextNode(message));

        var dismiss = document.createElement('button');
        dismiss.type = 'button';
        dismiss.className = 'btn-close';
        dismiss.setAttribute('aria-label', 'Close');
        dismiss.addEventListener('click', function () {
            if (wrapper.parentNode) {
                wrapper.parentNode.removeChild(wrapper);
            }
        });
        alert.appendChild(dismiss);
        wrapper.appendChild(alert);

        document.body.appendChild(wrapper);

        window.setTimeout(function () {
            if (wrapper.parentNode) {
                wrapper.parentNode.removeChild(wrapper);
            }
        }, 5000);
    }

    var toastTimer = null;

    /**
     * Bottom "added to cart" toast. Every figure shown (name, quantity added,
     * cart count, cart total) comes straight from the server's JSON — the
     * browser never computes a total. Built with textContent (never
     * innerHTML) because the product name is data.
     */
    function showCartToast(data) {
        var existing = document.getElementById('cart-toast');
        if (existing && existing.parentNode) {
            existing.parentNode.removeChild(existing);
        }
        window.clearTimeout(toastTimer);

        var count = Number(data.itemCount || 0);
        var added = Number(data.addedQuantity || 0);
        var toast = document.createElement('div');
        toast.id = 'cart-toast';
        toast.className = 'cart-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        var body = document.createElement('div');
        body.className = 'cart-toast__body';

        var title = document.createElement('p');
        title.className = 'cart-toast__title';
        title.textContent = 'Added to cart';

        var line = document.createElement('p');
        line.className = 'cart-toast__line';
        line.textContent = added + ' × ' + (data.productName || 'Item');

        var summary = document.createElement('p');
        summary.className = 'cart-toast__summary';
        summary.textContent = 'Cart: ' + count + (count === 1 ? ' item' : ' items') + ' · ₹' + Number(data.cartTotal || 0).toFixed(2);

        body.appendChild(title);
        body.appendChild(line);
        body.appendChild(summary);

        var actions = document.createElement('div');
        actions.className = 'cart-toast__actions';

        var view = document.createElement('a');
        view.className = 'cart-toast__view';
        view.href = data.cartUrl || '/shopping-cart';
        view.textContent = 'View Cart';

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'cart-toast__close';
        close.setAttribute('aria-label', 'Dismiss');
        close.textContent = '×';
        close.addEventListener('click', function () {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        });

        actions.appendChild(view);
        actions.appendChild(close);
        toast.appendChild(body);
        toast.appendChild(actions);
        document.body.appendChild(toast);

        toastTimer = window.setTimeout(function () {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 6000);
    }

    function updateHeaderCart(data) {
        var subtotalEl = document.getElementById('mini-cart-subtotal');
        var miniCart = document.getElementById('mini-cart');

        if (typeof data.itemCount !== 'undefined') {
            Array.prototype.forEach.call(document.querySelectorAll('[data-cart-count]'), function (el) {
                el.textContent = data.itemCount;
            });
        }
        if (subtotalEl && typeof data.subtotal !== 'undefined') {
            subtotalEl.textContent = '₹' + Number(data.subtotal).toFixed(2);
        }
        if (miniCart && typeof data.miniCartHtml === 'string') {
            miniCart.innerHTML = data.miniCartHtml;
        }
    }

    function shouldIntercept(form) {
        var action = form.getAttribute('data-cart-form');

        if (action === 'add') {
            return true;
        }

        // A remove from the header drawer — except on the cart page itself, whose table and totals would then be
        // stale: there the native submit reloads the page with everything in step.
        if (action === 'remove' && form.closest('#mini-cart') && ! document.querySelector('.shoping-cart')) {
            return true;
        }

        return false;
    }

    function methodFor(form) {
        var spoof = form.querySelector('input[name="_method"]');

        return spoof ? spoof.value : (form.getAttribute('method') || 'POST');
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (! (form instanceof HTMLFormElement) || ! form.hasAttribute('data-cart-form')) {
            return;
        }

        // Buy Now leaves the page for the checkout: a normal form post, never the add-to-cart toast.
        if (event.submitter && event.submitter.name === 'buy_now') {
            return;
        }

        if (! shouldIntercept(form)) {
            return;
        }

        event.preventDefault();

        var submitButton = form.querySelector('button[type="submit"]');
        if (submitButton) {
            submitButton.disabled = true;
        }

        // The rejected first attempt changed nothing on the server, so one retry with the fresh token is safe;
        // a guest's cart is still there afterwards (GuestCartRecovery).
        function send(retried) {
            return fetch(form.getAttribute('action'), {
                method: methodFor(form),
                headers: {
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
                body: new FormData(form),
            }).then(function (response) {
                return response.json().catch(function () {
                    return { success: false, message: 'Something went wrong. Please try again.' };
                }).then(function (data) {
                    if (response.status === 419 && ! retried && applyFreshToken(data.csrf_token)) {
                        return send(true);
                    }
                    if (response.status === 419) {
                        return { success: false, message: data.message || 'Your session expired. Please refresh the page and try again.' };
                    }
                    return data;
                });
            });
        }

        send(false)
            .then(function (data) {
                updateHeaderCart(data);

                // A real add (something actually went into the cart) gets the
                // rich toast; errors, removals and "already at max stock"
                // (nothing added) keep the plain flash message.
                if (data.success && Number(data.addedQuantity || 0) > 0 && data.productName) {
                    showCartToast(data);
                    // Added, but less than asked for (stock cap): the toast shows what was added, this says why.
                    if (data.message && /stock|adjusted|only/i.test(data.message)) {
                        flashMessage('success', data.message);
                    }
                } else {
                    flashMessage(data.success ? 'success' : 'error', data.message);
                }
            })
            .catch(function () {
                flashMessage('error', 'Something went wrong. Please try again.');
            })
            .finally(function () {
                if (submitButton) {
                    submitButton.disabled = false;
                }
            });
    });
})();
