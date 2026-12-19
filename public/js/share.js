/*
 * Product sharing (no libraries, no third-party scripts, nothing sent anywhere until the shopper picks a channel).
 *
 * Any [data-share-open] button opens ONE shared native <dialog> (created on first use): WhatsApp, Facebook,
 * Telegram, Email, Copy link, and "More options" (navigator.share, the device share sheet) where supported.
 * Instagram and YouTube have no web share endpoint for links, so they are reached through Copy link or the device
 * share sheet rather than a fake button. Native <dialog> gives Escape and focus trapping; this adds backdrop click,
 * focus restore and a live "Link copied" confirmation. All text is set with textContent; URLs are encoded.
 */
(function () {
    'use strict';

    var dialog = null;
    var titleEl = null;
    var statusEl = null;
    var links = {};
    var nativeBtn = null;
    var opener = null;
    var current = { url: '', title: '' };

    var ICONS = {
        whatsapp: '<path d="M10 2a8 8 0 0 0-6.9 12l-1 3.9 4-1A8 8 0 1 0 10 2Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M7.3 6.6c.2-.4.4-.4.6-.4h.5c.2 0 .4 0 .5.4l.7 1.6c.1.2 0 .4-.1.5l-.5.6c-.1.1-.1.3 0 .5.5.9 1.4 1.8 2.4 2.3.2.1.4.1.5 0l.6-.6c.1-.2.3-.2.5-.1l1.5.7c.2.1.3.2.3.4 0 .7-.5 1.4-1.3 1.5-.9.2-2.2 0-3.9-1.3-1.6-1.2-2.4-2.8-2.6-3.6-.2-.8.1-1.3.3-1.5Z" fill="currentColor"/>',
        facebook: '<path d="M11.2 18v-7h2.3l.4-2.7h-2.7V6.6c0-.8.3-1.3 1.4-1.3H14V2.9a19 19 0 0 0-2.1-.1c-2.1 0-3.5 1.3-3.5 3.6v2H6.1V11h2.3v7h2.8Z" fill="currentColor"/>',
        telegram: '<path d="M17.5 3.2 2.8 8.9c-.8.3-.8 1.1 0 1.3l3.7 1.2 1.4 4.4c.2.6.9.7 1.3.3l2-1.9 3.8 2.8c.6.4 1.3.1 1.5-.6L19 4.2c.2-.9-.6-1.4-1.5-1Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="m6.6 11.4 8.2-5.2-6.2 6.3" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>',
        email: '<rect x="2.5" y="4.5" width="15" height="11" rx="1.5" stroke="currentColor" stroke-width="1.5"/><path d="m3 5.5 7 5.5 7-5.5" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>',
        copy: '<rect x="6.5" y="6.5" width="10" height="10" rx="1.5" stroke="currentColor" stroke-width="1.5"/><path d="M13.5 6.5V4.5a1 1 0 0 0-1-1h-8a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h2" stroke="currentColor" stroke-width="1.5"/>',
        more: '<circle cx="4.5" cy="10" r="1.5" fill="currentColor"/><circle cx="10" cy="10" r="1.5" fill="currentColor"/><circle cx="15.5" cy="10" r="1.5" fill="currentColor"/>'
    };

    function icon(name) {
        var span = document.createElement('span');
        span.className = 'share-dialog__icon share-dialog__icon--' + name;
        span.setAttribute('aria-hidden', 'true');
        span.innerHTML = '<svg width="20" height="20" viewBox="0 0 20 20" fill="none" focusable="false">' + ICONS[name] + '</svg>';
        return span;
    }

    function option(tag, name, label) {
        var el = document.createElement(tag);
        el.className = 'share-dialog__option';
        if (tag === 'button') {
            el.type = 'button';
        }
        el.appendChild(icon(name));
        var text = document.createElement('span');
        text.textContent = label;
        el.appendChild(text);
        return el;
    }

    function build() {
        dialog = document.createElement('dialog');
        dialog.className = 'share-dialog';
        dialog.setAttribute('aria-labelledby', 'share-dialog-title');

        var panel = document.createElement('div');
        panel.className = 'share-dialog__panel';

        var head = document.createElement('div');
        head.className = 'share-dialog__head';
        var heading = document.createElement('div');
        var eyebrow = document.createElement('p');
        eyebrow.className = 'share-dialog__eyebrow';
        eyebrow.textContent = 'Share this product';
        titleEl = document.createElement('h2');
        titleEl.className = 'share-dialog__title';
        titleEl.id = 'share-dialog-title';
        heading.appendChild(eyebrow);
        heading.appendChild(titleEl);

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'share-dialog__close';
        close.setAttribute('aria-label', 'Close share options');
        close.innerHTML = '<svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M2 2l10 10M12 2L2 12" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>';
        close.addEventListener('click', function () { dialog.close(); });
        head.appendChild(heading);
        head.appendChild(close);

        var list = document.createElement('div');
        list.className = 'share-dialog__options';

        [['whatsapp', 'WhatsApp'], ['facebook', 'Facebook'], ['telegram', 'Telegram'], ['email', 'Email']].forEach(function (entry) {
            var a = option('a', entry[0], entry[1]);
            if (entry[0] !== 'email') {
                a.target = '_blank';
                a.rel = 'noopener noreferrer';
            }
            a.addEventListener('click', function () {
                window.setTimeout(function () { if (dialog.open) { dialog.close(); } }, 150);
            });
            links[entry[0]] = a;
            list.appendChild(a);
        });

        var copyBtn = option('button', 'copy', 'Copy link');
        copyBtn.addEventListener('click', copyLink);
        list.appendChild(copyBtn);

        if (typeof navigator.share === 'function') {
            nativeBtn = option('button', 'more', 'More options');
            nativeBtn.addEventListener('click', nativeShare);
            list.appendChild(nativeBtn);
        }

        var hint = document.createElement('p');
        hint.className = 'share-dialog__hint';
        hint.textContent = 'For Instagram or YouTube, copy the link and paste it into your bio, story link sticker or video description.';

        statusEl = document.createElement('p');
        statusEl.className = 'share-dialog__status';
        statusEl.setAttribute('role', 'status');
        statusEl.setAttribute('aria-live', 'polite');

        panel.appendChild(head);
        panel.appendChild(list);
        panel.appendChild(statusEl);
        panel.appendChild(hint);
        dialog.appendChild(panel);
        document.body.appendChild(dialog);

        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) {
                dialog.close();
            }
        });
        dialog.addEventListener('close', function () {
            document.documentElement.classList.remove('share-lock');
            if (opener && typeof opener.focus === 'function') {
                opener.focus();
            }
        });
    }

    function message() {
        return current.title + ' – ' + current.url;
    }

    function setStatus(text) {
        statusEl.textContent = '';
        window.setTimeout(function () { statusEl.textContent = text; }, 30);
    }

    function fallbackCopy(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.top = '-1000px';
        area.style.opacity = '0';
        dialog.appendChild(area);
        area.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        dialog.removeChild(area);
        return ok;
    }

    function copyLink() {
        var done = function () { setStatus('Link copied.'); };
        var failed = function () {
            if (fallbackCopy(current.url)) {
                done();
            } else {
                setStatus('Could not copy automatically. Link: ' + current.url);
            }
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(current.url).then(done, failed);
        } else {
            failed();
        }
    }

    function nativeShare() {
        navigator.share({ title: current.title, text: current.title, url: current.url })
            .then(function () { if (dialog.open) { dialog.close(); } })
            .catch(function () { /* cancelled by the shopper: keep the dialog open */ });
    }

    function urlFor(trigger) {
        var url = trigger.getAttribute('data-share-url') || window.location.href;
        var selector = trigger.getAttribute('data-share-variant-input');
        if (selector) {
            var input = document.querySelector(selector);
            var chosen = input ? String(input.value || '') : '';
            var fallback = trigger.getAttribute('data-share-default-variant') || '';
            if (/^\d+$/.test(chosen) && chosen !== fallback) {
                url += (url.indexOf('?') === -1 ? '?' : '&') + 'variant=' + chosen;
            }
        }
        return url;
    }

    function openFor(trigger) {
        if (!dialog) {
            build();
        }
        opener = trigger;
        current.url = urlFor(trigger);
        current.title = trigger.getAttribute('data-share-title') || document.title;

        titleEl.textContent = current.title;
        statusEl.textContent = '';
        links.whatsapp.href = 'https://wa.me/?text=' + encodeURIComponent(message());
        links.facebook.href = 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(current.url);
        links.telegram.href = 'https://t.me/share/url?url=' + encodeURIComponent(current.url) + '&text=' + encodeURIComponent(current.title);
        links.email.href = 'mailto:?subject=' + encodeURIComponent(current.title) + '&body=' + encodeURIComponent(message());

        document.documentElement.classList.add('share-lock');
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    }

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest ? event.target.closest('[data-share-open]') : null;
        if (trigger) {
            event.preventDefault();
            openFor(trigger);
        }
    });
})();
