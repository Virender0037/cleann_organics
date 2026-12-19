{{-- Inline (a few lines, needed on three pages) so a deploy has no extra public file to copy to public_html. --}}
@once
    <script>
        (function () {
            var selector = '[data-google-button]';

            function setBusy(button, busy) {
                var label = button.querySelector('[data-google-label]');
                if (busy) {
                    label.setAttribute('data-text', label.textContent);
                    label.textContent = 'Opening Google…';
                    button.setAttribute('aria-disabled', 'true');
                } else if (button.getAttribute('aria-disabled') === 'true') {
                    label.textContent = label.getAttribute('data-text');
                    button.removeAttribute('aria-disabled');
                }
            }

            document.addEventListener('click', function (event) {
                var button = event.target.closest ? event.target.closest(selector) : null;
                if (!button) { return; }
                if (button.getAttribute('aria-disabled') === 'true') { event.preventDefault(); return; }
                if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey) { return; }
                if (button.form && !button.form.checkValidity()) { return; } // the browser shows what is missing
                setBusy(button, true);
                // If Google never opens (offline, download blocked), give the button back.
                setTimeout(function () { setBusy(button, false); }, 15000);
            });

            // Coming back from Google with the Back button can restore this page with the button still busy.
            window.addEventListener('pageshow', function () {
                document.querySelectorAll(selector).forEach(function (button) { setBusy(button, false); });
            });
        })();
    </script>
@endonce
