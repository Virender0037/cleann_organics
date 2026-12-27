/**
 * Storefront interactions added with the 2026 redesign. No dependencies; every feature here is an enhancement of
 * markup that already works without it (menus are links, the search box is a form).
 */
(function () {
    'use strict';

    /* ---------- Dropdown menus (category menu, account menu) ---------- */
    var menus = Array.prototype.slice.call(document.querySelectorAll('[data-menu]'));

    function setMenu(menu, open) {
        menu.classList.toggle('is-open', open);
        var button = menu.querySelector('[data-menu-button]');
        if (button) {
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    menus.forEach(function (menu) {
        var button = menu.querySelector('[data-menu-button]');
        var openedByHover = false;

        button.addEventListener('click', function () {
            // A mouse has already opened it by hovering: that click must not close it again.
            if (openedByHover) {
                openedByHover = false;
                return;
            }
            var open = ! menu.classList.contains('is-open');
            menus.forEach(function (other) { setMenu(other, false); });
            setMenu(menu, open);
        });

        if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
            menu.addEventListener('mouseenter', function () {
                openedByHover = ! menu.classList.contains('is-open');
                menus.forEach(function (other) { if (other !== menu) { setMenu(other, false); } });
                setMenu(menu, true);
            });
            menu.addEventListener('mouseleave', function () {
                openedByHover = false;
                setMenu(menu, false);
            });
        }

        menu.addEventListener('focusout', function (event) {
            if (event.relatedTarget && ! menu.contains(event.relatedTarget)) {
                setMenu(menu, false);
            }
        });
    });

    document.addEventListener('click', function (event) {
        menus.forEach(function (menu) {
            if (! menu.contains(event.target)) {
                setMenu(menu, false);
            }
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }
        menus.forEach(function (menu) {
            if (menu.classList.contains('is-open')) {
                setMenu(menu, false);
                menu.querySelector('[data-menu-button]').focus();
            }
        });
    });

    /* ---------- Search suggestions ---------- */
    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text) {
            node.textContent = text;
        }
        return node;
    }

    Array.prototype.forEach.call(document.querySelectorAll('form[data-search]'), function (form) {
        var input = form.querySelector('input[type="search"]');
        var list = form.querySelector('.sf-suggest');
        var timer = null;
        var latest = 0;
        var cache = {};
        var active = -1;

        function options() {
            return Array.prototype.slice.call(list.querySelectorAll('a'));
        }

        function close() {
            list.hidden = true;
            active = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }

        function option(url) {
            var link = el('a');
            link.href = url;
            link.setAttribute('role', 'option');
            link.setAttribute('aria-selected', 'false');
            link.tabIndex = -1;
            return link;
        }

        function render(term, data) {
            list.textContent = '';
            if (! data.products.length && ! data.categories.length) {
                list.appendChild(el('p', 'sf-suggest__none', 'No products found for “' + term + '”.'));
            }
            if (data.categories.length) {
                list.appendChild(el('p', 'sf-suggest__label', 'Categories'));
                data.categories.forEach(function (category) {
                    var link = option(category.url);
                    link.textContent = category.name;
                    list.appendChild(link);
                });
            }
            if (data.products.length) {
                list.appendChild(el('p', 'sf-suggest__label', 'Products'));
                data.products.forEach(function (product) {
                    var link = option(product.url);
                    var image = el('img');
                    image.src = product.image;
                    image.alt = '';
                    image.width = 48;
                    image.height = 48;
                    var name = el('span', 'sf-suggest__name', product.name);
                    if (product.category) {
                        name.appendChild(el('small', '', product.category));
                    }
                    link.appendChild(image);
                    link.appendChild(name);
                    if (product.price) {
                        link.appendChild(el('span', 'sf-suggest__price', product.price));
                    }
                    list.appendChild(link);
                });
                var all = option(form.getAttribute('action') + '?search=' + encodeURIComponent(term));
                all.className = 'sf-suggest__all';
                all.textContent = 'See all results';
                list.appendChild(all);
            }
            options().forEach(function (link, index) { link.id = list.id + '-' + index; });
            active = -1;
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function load() {
            var term = input.value.trim();
            if (term.length < 2) {
                close();
                return;
            }
            if (cache[term]) {
                render(term, cache[term]);
                return;
            }
            var request = ++latest;
            fetch(form.getAttribute('data-suggest-url') + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (response) { return response.ok ? response.json() : null; })
                .then(function (data) {
                    // Only the newest request may draw, and only while the box is still being used.
                    if (! data || request !== latest || ! form.contains(document.activeElement)) {
                        return;
                    }
                    cache[term] = data;
                    render(term, data);
                })
                .catch(function () { /* suggestions are optional: Enter still searches */ });
        }

        input.addEventListener('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(load, 220);
        });
        input.addEventListener('focus', function () {
            if (input.value.trim().length >= 2 && input.value !== input.defaultValue) {
                load();
            }
        });
        input.addEventListener('keydown', function (event) {
            var links = options();
            if (event.key === 'Escape' && ! list.hidden) {
                event.stopPropagation();
                close();
                return;
            }
            if (list.hidden || ! links.length) {
                return;
            }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                active = (active + (event.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
                links.forEach(function (link, index) {
                    link.classList.toggle('is-active', index === active);
                    link.setAttribute('aria-selected', index === active ? 'true' : 'false');
                });
                input.setAttribute('aria-activedescendant', links[active].id);
                links[active].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault();
                window.location.href = links[active].href;
            }
        });
        document.addEventListener('click', function (event) {
            if (! form.contains(event.target)) {
                close();
            }
        });
        form.addEventListener('focusout', function (event) {
            if (event.relatedTarget && ! form.contains(event.relatedTarget)) {
                close();
            }
        });
        form.addEventListener('submit', function (event) {
            if (input.value.trim() === '') {
                event.preventDefault();
                input.focus();
            }
        });
    });

    /* ---------- On-screen keyboard: fixed bottom bars step aside while typing ---------- */
    var typing = 'input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), textarea';
    document.addEventListener('focusin', function (event) {
        if (event.target.matches && event.target.matches(typing)) {
            document.documentElement.classList.add('keyboard-open');
        }
    });
    document.addEventListener('focusout', function () {
        document.documentElement.classList.remove('keyboard-open');
    });

    /* Opening a page at #id behind the sticky header: leave room for it. */
    var header = document.querySelector('.sf-header');
    if (header) {
        document.documentElement.style.scrollPaddingTop = header.offsetHeight + 16 + 'px';
    }

    /* ---------- Confirmation: <form data-confirm="question" data-confirm-button="label"> ---------- */
    document.addEventListener('submit', function (event) {
        var form = event.target;
        var question = form.getAttribute('data-confirm');
        if (! question || form.dataset.confirmed === '1' || typeof HTMLDialogElement === 'undefined') {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();

        var dialog = document.createElement('dialog');
        dialog.className = 'sf-confirm';
        var text = document.createElement('p');
        text.id = 'sf-confirm-text';
        text.textContent = question;
        dialog.setAttribute('aria-labelledby', text.id);
        var row = document.createElement('div');
        var button = function (label, className) {
            var element = document.createElement('button');
            element.type = 'button';
            element.className = className;
            element.textContent = label;
            row.appendChild(element);
            return element;
        };
        button('Go back', 'button button--md button--outline').addEventListener('click', function () { dialog.close(); });
        button(form.getAttribute('data-confirm-button') || 'Continue', 'button button--md').addEventListener('click', function () {
            form.dataset.confirmed = '1';
            dialog.close();
            form.requestSubmit();
        });
        dialog.addEventListener('close', function () { dialog.remove(); });
        dialog.appendChild(text);
        dialog.appendChild(row);
        document.body.appendChild(dialog);
        dialog.showModal();
    }, true);

    /* ---------- Account menu on phones: bring the current page's entry into view ---------- */
    var currentEntry = document.querySelector('.sf-acnav .is-active');
    if (currentEntry) {
        var accountNav = currentEntry.closest('.sf-acnav');
        accountNav.scrollLeft = currentEntry.offsetLeft - (accountNav.clientWidth - currentEntry.offsetWidth) / 2;
    }

    /* ---------- Keep the scroll position when a form reloads the same page (cart quantity, address choice) ---------- */
    var SCROLL_KEY = 'sf-scroll';
    document.addEventListener('submit', function (event) {
        if (event.target.hasAttribute('data-keep-scroll')) {
            try { sessionStorage.setItem(SCROLL_KEY, JSON.stringify([location.pathname, window.scrollY, Date.now()])); } catch (e) { /* storage blocked */ }
        }
    });
    try {
        var saved = JSON.parse(sessionStorage.getItem(SCROLL_KEY) || 'null');
        sessionStorage.removeItem(SCROLL_KEY);
        if (saved && saved[0] === location.pathname && Date.now() - saved[2] < 15000) {
            window.scrollTo(0, saved[1]);
        }
    } catch (e) { /* storage blocked */ }

    /* ---------- Pictures that cannot be loaded: first try the uploaded file itself, then show a neutral drawing ---------- */
    var NO_PICTURE = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" fill="#f1f5ee"/><path d="M38 80l16-20 11 13 8-9 14 16z" fill="#b9cbb0"/><circle cx="76" cy="46" r="7" fill="#b9cbb0"/></svg>');
    function repairPicture(image) {
        if (image.hasAttribute('srcset')) {
            image.removeAttribute('srcset');
            image.src = image.getAttribute('src');
        } else if (image.getAttribute('src') && image.src !== NO_PICTURE) {
            image.src = NO_PICTURE;
        }
    }
    document.addEventListener('error', function (event) {
        if (event.target instanceof HTMLImageElement) {
            repairPicture(event.target);
        }
    }, true);
    Array.prototype.forEach.call(document.images, function (image) {
        if (image.complete && image.naturalWidth === 0 && image.currentSrc) {
            repairPicture(image);
        }
    });
})();
