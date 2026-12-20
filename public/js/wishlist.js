/**
 * Wishlist heart-button enhancement — the AJAX counterpart to cart.js's
 * "add to cart" upgrade.
 *
 * Every wishlist form is first and foremost a real <form method="POST">
 * (method-spoofed for DELETE), so add/remove work with zero JavaScript via
 * a normal submit + redirect + flashed session message. This script only
 * upgrades the heart-toggle button on product cards and the product detail
 * page to a no-reload experience — it deliberately does NOT intercept the
 * "remove" forms on the wishlist page itself (resources/views/wishlist.blade.php),
 * since removing there means dropping a whole row out of a list, the exact
 * same class of interaction cart.js leaves as a native submit on the full
 * cart page. Only forms marked data-wishlist-toggle (product-card and PDP)
 * are handled here.
 */
(function () {
    'use strict';

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    // Same as cart.js: a 419 carries the session's current token; put it on the page so forms work again.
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

    // Only ever navigate to a sign-in page on this site.
    function goToSignIn(url) {
        try {
            var target = new URL(url, window.location.href);
            if (target.origin === window.location.origin) {
                window.location.href = target.href;
                return true;
            }
        } catch (e) { /* fall through */ }
        return false;
    }

    function flashMessage(type, message) {
        if (! message) {
            return;
        }

        // Fixed on screen (not inserted at the top of the document, where a shopper scrolled down a long page — or
        // looking at the cart drawer — never saw it). textContent: the message comes from the server.
        var previous = document.querySelector('[data-wishlist-flash]');
        if (previous && previous.parentNode) {
            previous.parentNode.removeChild(previous);
        }

        var wrapper = document.createElement('div');
        wrapper.className = 'site-notice';
        wrapper.setAttribute('data-wishlist-flash', '');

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

    function updateHeaderWishlistCount(count) {
        if (typeof count === 'undefined') {
            return;
        }
        Array.prototype.forEach.call(document.querySelectorAll('[data-wishlist-count]'), function (el) {
            el.textContent = count;
        });
    }

    /** Flips a toggle form (and its button's visual state) between its "add" and "remove" shape. */
    function applyWishlistedState(form, wishlisted) {
        form.setAttribute('data-wishlisted', wishlisted ? 'true' : 'false');

        var existingMethodInput = form.querySelector('input[name="_method"]');
        var existingProductIdInput = form.querySelector('input[name="product_id"]');

        if (wishlisted) {
            form.setAttribute('action', form.getAttribute('data-destroy-url'));
            if (existingProductIdInput) {
                existingProductIdInput.remove();
            }
            if (! existingMethodInput) {
                var methodInput = document.createElement('input');
                methodInput.type = 'hidden';
                methodInput.name = '_method';
                methodInput.value = 'DELETE';
                form.appendChild(methodInput);
            }
        } else {
            form.setAttribute('action', form.getAttribute('data-store-url'));
            if (existingMethodInput) {
                existingMethodInput.remove();
            }
            if (! existingProductIdInput) {
                var productIdInput = document.createElement('input');
                productIdInput.type = 'hidden';
                productIdInput.name = 'product_id';
                productIdInput.value = form.getAttribute('data-product-id');
                form.appendChild(productIdInput);
            }
        }

        var button = form.querySelector('button[type="submit"]');
        var path = form.querySelector('svg path');

        if (button) {
            button.setAttribute('aria-pressed', wishlisted ? 'true' : 'false');
        }
        if (path) {
            path.setAttribute('fill', wishlisted ? 'currentColor' : 'none');
        }
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (! (form instanceof HTMLFormElement) || ! form.hasAttribute('data-wishlist-toggle')) {
            return;
        }

        event.preventDefault();

        // Guests (the server renders data-login-url only for them): the wishlist needs an account — go straight to
        // sign-in. The 401 branch below covers a session that expired after the page was rendered.
        if (form.getAttribute('data-login-url')) {
            window.location.href = form.getAttribute('data-login-url');

            return;
        }

        var submitButton = form.querySelector('button[type="submit"]');
        if (submitButton) {
            submitButton.disabled = true;
        }

        var wasWishlisted = form.getAttribute('data-wishlisted') === 'true';
        var methodInput = form.querySelector('input[name="_method"]');
        var method = methodInput ? methodInput.value : (form.getAttribute('method') || 'POST');

        // The wishlist needs a sign-in. If the session ended after this page was rendered the server answers 401
        // (signed out) or 419 (stale token) with a readable message and login_url; a 419 without login_url is just a
        // stale token, so retry once with the fresh one (the rejected attempt changed nothing).
        function send(retried) {
            return fetch(form.getAttribute('action'), {
                method: method,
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
                    var loginUrl = data.login_url || form.getAttribute('data-login-url');

                    if (response.status === 419) {
                        applyFreshToken(data.csrf_token);
                        if (! data.login_url && ! retried && data.csrf_token) {
                            return send(true);
                        }
                    }

                    if ((response.status === 401 || response.status === 419) && loginUrl) {
                        flashMessage('error', data.message || 'Please sign in to continue.');
                        window.setTimeout(function () { goToSignIn(loginUrl); }, 1200);
                        return null;
                    }

                    return data;
                });
            });
        }

        send(false)
            .then(function (data) {
                if (! data) {
                    return;
                }
                if (data.success) {
                    applyWishlistedState(form, ! wasWishlisted);
                }
                updateHeaderWishlistCount(data.wishlistCount);
                flashMessage(data.success ? 'success' : 'error', data.message);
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
