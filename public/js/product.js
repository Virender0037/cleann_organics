/**
 * Product page: variants, quantity pricing, gallery, delivery check. All prices come from the server (#product-data);
 * the server recalculates every price again when the cart is written.
 */
(function () {
        'use strict';

        var dataNode = document.getElementById('product-data');
        if (! dataNode) {
            return;
        }
        var data = JSON.parse(dataNode.textContent);
        var variants = data.variants;
            // Tracks whichever variant is currently selected so the
            // tier-pricing helper (triggered by +/-, manual input, or a
            // variant switch) always knows which tier list to read from.
            var currentVariantId = data.defaultVariant;

            function formatMoney(value) {
                return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            // Mirrors ProductVariant::unitPriceForQuantity()'s exact selection
            // rule (see app/Models/ProductVariant.php): the highest-threshold
            // tier whose quantity is <= the given quantity, or the first
            // (lowest) tier if none qualify. variant.tiers is already sorted
            // ascending by quantity (ProductController::variantsPayload()).
            // This is the ONE place tier selection happens client-side —
            // every quantity change (+, -, manual input, variant switch)
            // goes through it, both here and initially on page load.
            function findActiveTier(tiers, quantity) {
                if (! tiers.length) {
                    return null;
                }
                var applicable = null;
                for (var i = 0; i < tiers.length; i++) {
                    if (tiers[i].quantity <= quantity) {
                        applicable = tiers[i];
                    }
                }
                return applicable || tiers[0];
            }

            function currentQuantity() {
                var counter = document.getElementById('counter-btn-counter');
                var qty = counter ? parseInt(counter.value, 10) : 1;
                return (qty && qty > 0) ? qty : 1;
            }

            // Hand-drawn in the same stroke style already used by every
            // other icon on this page (stroke="currentColor", round
            // caps/joins) — not a new icon library. No gift/tag icon
            // already existed anywhere in the codebase to reuse (checked
            // before drawing these), unlike the trust-row icons below,
            // which do reuse existing site SVGs.
            var TIER_GIFT_ICON = '<svg width="15" height="15" viewBox="0 0 18 18" fill="none" xmlns="http://www.w3.org/2000/svg">'
                + '<path d="M2.5 7.5H15.5V15C15.5 15.8284 14.8284 16.5 14 16.5H4C3.17157 16.5 2.5 15.8284 2.5 15V7.5Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />'
                + '<path d="M1.5 4.5H16.5V7.5H1.5V4.5Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />'
                + '<path d="M9 4.5V16.5" stroke="currentColor" stroke-width="1.4" />'
                + '<path d="M9 4.5C9 4.5 6.5 4.5 5.5 3.2C4.7 2.15 5.5 1 6.5 1C8 1 9 2.5 9 4.5Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />'
                + '<path d="M9 4.5C9 4.5 11.5 4.5 12.5 3.2C13.3 2.15 12.5 1 11.5 1C10 1 9 2.5 9 4.5Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />'
                + '</svg>';
            var TIER_CHECK_ICON = '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">'
                + '<path d="M13.3333 4L6 11.3333L2.66667 8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />'
                + '</svg>';
            // Section 2's "Volume Price Applied!" status box icon — a larger
            // tag shape, matching the reference's more prominent icon there.
            var TIER_TAG_ICON = '<svg width="18" height="18" viewBox="0 0 22 22" fill="none" xmlns="http://www.w3.org/2000/svg">'
                + '<path d="M20 12.6L11.4 21.2C11.0343 21.5656 10.5375 21.7709 10.02 21.7709C9.50247 21.7709 9.00571 21.5656 8.64 21.2L1 13.56V4C1 2.34315 2.34315 1 4 1H13.56L20 7.44C20.7714 8.21143 20.7714 9.82857 20 10.6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />'
                + '<circle cx="6.5" cy="6.5" r="1.5" fill="currentColor" />'
                + '</svg>';

            // Renders the prominent unit price, the quantity-based pricing
            // panel, and the total/incentive banner — all from the same
            // computed state (findActiveTier() + currentQuantity() above);
            // this function only decides how to DISPLAY that state, it
            // never recomputes it differently. This is client-side UX only
            // — the server always recomputes the real price from the same
            // unitPriceForQuantity() rule when the cart is actually written
            // to (see CartService), so nothing here is ever trusted as the
            // real price.
            function applyTierPricing(variant) {
                var priceBlock = document.getElementById('price-block');
                var tiersPanel = document.getElementById('price-tiers-panel');
                var tiersList = document.getElementById('price-tiers');
                var feedback = document.getElementById('tier-pricing-feedback');
                if (! priceBlock || ! tiersPanel || ! tiersList || ! feedback) {
                    return;
                }

                if (! variant || ! variant.tiers.length) {
                    priceBlock.classList.remove('has-tiers');
                    priceBlock.innerHTML = '<div class="products__content-price__main"><h2 class="font-body--xxxl-500" id="price-current">Price unavailable</h2></div>';
                    tiersPanel.hidden = true;
                    tiersList.innerHTML = '';
                    feedback.innerHTML = '';
                    return;
                }

                var tiers = variant.tiers;
                var quantity = currentQuantity();
                var activeTier = findActiveTier(tiers, quantity);
                var activeIndex = tiers.indexOf(activeTier);
                var baseTier = tiers[0];
                // A real, currently-active volume discount — false at the
                // base (1st) tier even for a tiered variant, so qty 1-9 in
                // the example never shows a fabricated savings badge.
                var isDiscounted = variant.has_multiple_tiers && activeIndex > 0;

                priceBlock.classList.toggle('has-tiers', variant.has_multiple_tiers);

                // --- Section 1: prominent unit price + discount badges ---
                var priceHtml = '<div class="products__content-price__main">';
                // At the base quantity: the variant's MRP comparison ("53% OFF ~~₹399~~"), from the server's
                // PricePresenter — never computed here. Bulk tiers keep their own "You save" comparison below.
                var mrp = activeIndex === 0 ? variant.presentation : null;
                if (mrp && mrp.compare) {
                    priceHtml += '<div class="price-discount-row price-discount-row--mrp" id="price-discount-row">'
                        + '<span class="price-line__off">' + mrp.percent + '% OFF</span>'
                        + '<del class="font-body--xxl-400 price-original" id="price-compare"><span class="visually-hidden">Original price </span>' + formatMoney(mrp.compare) + '</del>'
                        + '</div>';
                }
                priceHtml += '<h2 class="font-body--xxxl-500">';
                priceHtml += '<span id="price-current">' + formatMoney(activeTier.price) + '</span>';
                if (variant.has_multiple_tiers) {
                    priceHtml += '<span class="font-body--md-400 price-each" id="price-each">each</span>';
                }
                priceHtml += '</h2>';

                if (mrp && mrp.compare) {
                    // Shown above the price already.
                } else if (activeIndex > 0 && activeTier.compare_price && variant.compare_allowed) {
                    // Existing same-quantity compare_price mechanic (two
                    // tiers sharing one quantity, see pricingTiers()) — a
                    // different case from the base-vs-active comparison
                    // below, and unconditionally preserved as-is.
                    priceHtml += '<div class="price-discount-row" id="price-discount-row">'
                        + '<del class="font-body--xxl-400 price-original" id="price-compare">' + formatMoney(activeTier.compare_price) + '</del>'
                        + '</div>';
                } else if (isDiscounted) {
                    var savingsPerItem = baseTier.price - activeTier.price;
                    priceHtml += '<div class="price-discount-row" id="price-discount-row">'
                        + '<del class="font-body--xxl-400 price-original" id="price-compare">' + formatMoney(baseTier.price) + '</del>'
                        + '<span class="price-savings-pill">You save ' + formatMoney(savingsPerItem) + '</span>'
                        + '</div>';
                }
                priceHtml += '</div>';

                // Right-side "Volume Price Applied!" status box — only
                // rendered while a real discount is active, exactly like
                // the savings pill above; nothing fake shown otherwise.
                if (isDiscounted) {
                    priceHtml += '<div class="products__content-price__status">'
                        + '<span class="products__content-price__status-icon">' + TIER_TAG_ICON + '</span>'
                        + '<span class="products__content-price__status-text">Volume Price<br>Applied!</span>'
                        + '</div>';
                }

                priceBlock.innerHTML = priceHtml;
                    var barPrice = document.getElementById('buybar-price');
                    if (barPrice) {
                        barPrice.textContent = formatMoney(activeTier.price);
                    }

                // --- Section 2: quantity-based pricing tier panel ---------
                if (! variant.has_multiple_tiers) {
                    tiersPanel.hidden = true;
                    tiersList.innerHTML = '';
                    feedback.innerHTML = '';
                    return;
                }

                tiersPanel.hidden = false;
                tiersList.innerHTML = tiers.map(function (tier, index) {
                    var isActive = index === activeIndex;
                    var isBest = index === tiers.length - 1;
                    var badges = '';
                    if (isActive) {
                        badges += '<span class="products__content-tier-panel__badge products__content-tier-panel__badge--active">Your current price</span>';
                    }
                    if (isBest) {
                        badges += '<span class="products__content-tier-panel__badge products__content-tier-panel__badge--best">Best price</span>';
                    }
                    return '<li class="products__content-tier-panel__row' + (isActive ? ' is-active' : '') + '">'
                        + '<span class="products__content-tier-panel__qty">' + tier.quantity + '+ qty</span>'
                        + '<span class="products__content-tier-panel__price">' + formatMoney(tier.price) + ' <span class="products__content-tier-panel__unit">each</span></span>'
                        + '<span class="products__content-tier-panel__badges">' + badges + '</span>'
                        + '</li>';
                }).join('');

                // --- Section 4: next-tier/best-price banner -----------
                var nextTier = activeIndex < tiers.length - 1 ? tiers[activeIndex + 1] : null;

                var bannerHtml;
                if (nextTier) {
                    var qtyToUnlock = nextTier.quantity - quantity;
                    bannerHtml = '<div class="products__content-tier-banner">'
                        + '<span class="products__content-tier-banner__icon">' + TIER_GIFT_ICON + '</span>'
                        + '<div class="products__content-tier-banner__text">'
                        + '<p class="products__content-tier-banner__primary">Buy ' + qtyToUnlock + ' more to unlock ' + formatMoney(nextTier.price) + ' each</p>'
                        + '<p class="products__content-tier-banner__secondary">Unlock the best volume price</p>'
                        + '</div></div>';
                } else {
                    bannerHtml = '<div class="products__content-tier-banner products__content-tier-banner--success">'
                        + '<span class="products__content-tier-banner__icon">' + TIER_CHECK_ICON + '</span>'
                        + '<div class="products__content-tier-banner__text">'
                        + '<p class="products__content-tier-banner__primary">Best volume price unlocked</p>'
                        + '<p class="products__content-tier-banner__secondary">You are getting our lowest unit price.</p>'
                        + '</div></div>';
                }

                feedback.innerHTML = bannerHtml;
            }

            function renderStock(variant) {
                var badge = document.getElementById('stock-badge');
                // Only the label text updates — the checkmark icon markup
                // beside it stays put, so a variant switch never wipes it
                // out the way overwriting the whole badge's textContent
                // would.
                var badgeLabel = document.getElementById('stock-badge-label');
                if (badgeLabel) {
                    badgeLabel.textContent = variant.stock_label;
                }
                badge.classList.toggle('stock-in', variant.purchasable);
                badge.classList.toggle('stock-out', ! variant.purchasable);

                var tabStock = document.getElementById('tab-stock-status');
                if (tabStock) {
                    tabStock.textContent = variant.stock_label;
                }

                var sku = document.getElementById('variant-sku');
                if (sku) {
                    sku.textContent = variant.sku || '—';
                }

                var counter = document.getElementById('counter-btn-counter');
                if (counter) {
                    counter.max = variant.purchasable ? variant.stock_quantity : 0;
                    // Re-clamp whatever quantity was already entered to the
                    // new variant's stock, rather than leaving a value the
                    // previous variant allowed but this one doesn't.
                    if (variant.purchasable && parseInt(counter.value || '1', 10) > variant.stock_quantity) {
                        counter.value = variant.stock_quantity;
                    }
                }

                // The quantity submitted with the form is always for
                // whichever variant is currently selected — this is what
                // makes "submitted variant ID changes on switch" true.
                var variantIdField = document.getElementById('add-to-cart-variant-id');
                if (variantIdField) {
                    variantIdField.value = variant.id;
                }

                Array.prototype.forEach.call(document.querySelectorAll('[data-purchase]'), function (button) {
                    button.disabled = ! variant.purchasable;
                    button.setAttribute('aria-disabled', (! variant.purchasable).toString());
                });
            }

            /* ---------- Gallery: main viewer, thumbnails, swipe, zoom, full screen ---------- */
        var viewer = document.getElementById('gallery-main-viewer');
        var mainImage = document.getElementById('main-viewer-image');
        var mainVideo = document.getElementById('main-viewer-video');
        var rail = document.getElementById('gallery-thumbs');
        var counter = document.getElementById('gallery-counter');
        var dialog = document.getElementById('gallery-dialog');
        var dialogImage = dialog ? dialog.querySelector('img') : null;
        var position = 0;

        function thumbs() {
            return Array.prototype.slice.call(rail.querySelectorAll('.gallery-item'));
        }

        // The smaller copies belong to one picture, so they always change together with it.
        function setPicture(image, url, srcset) {
            if (srcset) {
                image.srcset = srcset;
            } else {
                image.removeAttribute('srcset');
            }
            image.src = url;
        }

        function showInDialog() {
            dialogImage.classList.remove('is-zoomed');
            setPicture(dialogImage, thumbs()[position].dataset.url, thumbs()[position].dataset.srcset);
        }

        function showMedia(index) {
            var items = thumbs();
            if (! items.length) {
                return;
            }
            position = (index + items.length) % items.length;
            var item = items[position];
            items.forEach(function (other, i) {
                other.classList.toggle('active', i === position);
                other.setAttribute('aria-current', i === position ? 'true' : 'false');
            });
            // Scroll the rail itself, never the page.
            rail.scrollTo({
                left: item.offsetLeft - rail.clientWidth / 2 + item.clientWidth / 2,
                top: item.offsetTop - rail.clientHeight / 2 + item.clientHeight / 2,
            });

            var isVideo = item.dataset.type === 'video';
            mainVideo.pause();
            if (isVideo) {
                mainVideo.src = item.dataset.url;
            } else {
                setPicture(mainImage, item.dataset.url, item.dataset.srcset);
                mainVideo.removeAttribute('src');
            }
            mainVideo.hidden = ! isVideo;
            mainImage.hidden = isVideo;
            viewer.classList.toggle('is-video', isVideo);
            counter.textContent = (position + 1) + ' / ' + items.length;
            if (dialog.open) {
                showInDialog();
            }
        }

        function step(direction) {
            var items = thumbs();
            var next = position;
            // The full-screen view shows pictures only, so it steps over videos.
            do {
                next = (next + direction + items.length) % items.length;
            } while (dialog.open && items[next].dataset.type === 'video' && next !== position);
            showMedia(next);
        }

        function rebuildGallery(media) {
            var ordered = media.slice().sort(function (a, b) { return (b.is_primary ? 1 : 0) - (a.is_primary ? 1 : 0); });
            if (! ordered.length) {
                ordered = [{ type: 'image', url: data.placeholder }];
            }
            rail.textContent = '';
            ordered.forEach(function (item, index) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'gallery-item';
                button.dataset.type = item.type;
                button.dataset.url = item.url;
                button.dataset.srcset = item.srcset || '';
                button.setAttribute('aria-label', (item.type === 'video' ? 'Show video ' : 'Show picture ') + (index + 1));
                var preview = document.createElement(item.type === 'video' ? 'video' : 'img');
                if (item.type === 'video') {
                    preview.muted = true;
                    preview.playsInline = true;
                    preview.preload = 'metadata';
                } else {
                    preview.alt = '';
                    preview.sizes = '96px';
                    setPicture(preview, item.url, item.srcset);
                }
                if (item.type === 'video') {
                    preview.src = item.url;
                }
                button.appendChild(preview);
                rail.appendChild(button);
            });
            document.querySelector('.sf-gallery').classList.toggle('sf-gallery--single', ordered.length < 2);
            showMedia(0);
        }

        rail.addEventListener('click', function (event) {
            var item = event.target.closest('.gallery-item');
            if (item) {
                showMedia(thumbs().indexOf(item));
            }
        });

        Array.prototype.forEach.call(document.querySelectorAll('[data-gallery-step]'), function (button) {
            button.addEventListener('click', function () { step(Number(button.dataset.galleryStep)); });
        });

        [viewer, dialogImage].forEach(function (surface) {
            var start = null;
            surface.addEventListener('touchstart', function (event) {
                start = event.touches.length === 1 && ! dialogImage.classList.contains('is-zoomed')
                    ? { x: event.touches[0].clientX, y: event.touches[0].clientY } : null;
            }, { passive: true });
            surface.addEventListener('touchend', function (event) {
                if (! start) {
                    return;
                }
                var dx = event.changedTouches[0].clientX - start.x;
                var dy = event.changedTouches[0].clientY - start.y;
                start = null;
                if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.5 && thumbs().length > 1) {
                    step(dx < 0 ? 1 : -1);
                }
            }, { passive: true });
        });

        // Mouse only: magnify the part under the pointer (the CSS scales the picture on hover).
        if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
            viewer.addEventListener('mousemove', function (event) {
                var box = viewer.getBoundingClientRect();
                mainImage.style.transformOrigin = ((event.clientX - box.left) / box.width * 100) + '% ' + ((event.clientY - box.top) / box.height * 100) + '%';
            });
        }

        var openButton = document.getElementById('gallery-open');
        if (typeof dialog.showModal === 'function') {
            var openDialog = function () {
                dialog.showModal();
                showInDialog();
            };
            openButton.addEventListener('click', openDialog);
            mainImage.addEventListener('click', openDialog);
            dialogImage.addEventListener('click', function () { dialogImage.classList.toggle('is-zoomed'); });
            dialog.querySelector('[data-gallery-close]').addEventListener('click', function () { dialog.close(); });
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog || event.target.classList.contains('sf-lightbox__stage')) {
                    dialog.close();
                }
            });
            dialog.addEventListener('keydown', function (event) {
                if ((event.key === 'ArrowRight' || event.key === 'ArrowLeft') && thumbs().length > 1) {
                    step(event.key === 'ArrowRight' ? 1 : -1);
                }
            });
        } else {
            openButton.hidden = true;
        }

        /* ---------- Delivery check (rendered only while NimbusPost is connected) ---------- */
        var pin = document.getElementById('pincode-form');
        if (pin) {
            pin.addEventListener('submit', function (event) {
                event.preventDefault();
                var code = pin.querySelector('input').value.trim();
                var result = document.getElementById('pincode-result');
                var button = pin.querySelector('button');
                var say = function (state, message) {
                    result.className = 'sf-pin__result sf-pin__result--' + state;
                    result.textContent = message;
                };
                if (! /^[1-9][0-9]{5}$/.test(code)) {
                    say('unknown', 'Enter a 6-digit PIN code.');
                    return;
                }
                button.disabled = true;
                say('loading', 'Checking…');
                fetch(pin.action + '?pincode=' + encodeURIComponent(code) + '&variant=' + encodeURIComponent(currentVariantId || ''), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (response) { return response.ok || response.status === 422 ? response.json() : Promise.reject(); })
                    .then(function (answer) { say(answer.status || 'unknown', answer.message); })
                    .catch(function () { say('unknown', 'We could not check this PIN code right now. You can still place your order.'); })
                    .finally(function () { button.disabled = false; });
            });
        }

                function selectVariant(variantId) {
                var variant = variants[variantId];
                if (! variant) {
                    return;
                }
                currentVariantId = variantId;

                document.querySelectorAll('.variant-option').forEach(function (button) {
                    var isSelected = String(button.dataset.variantId) === String(variantId);
                    button.classList.toggle('active', isSelected);
                    button.setAttribute('aria-pressed', isSelected.toString());
                });

                // renderStock() first: it re-clamps the quantity input to
                // the new variant's stock, so applyTierPricing() below
                // reads the already-clamped quantity rather than one the
                // previous variant allowed but this one doesn't.
                renderStock(variant);
                applyTierPricing(variant);
                rebuildGallery(variant.media);
                if (window.CompareOffers) { window.CompareOffers.showVariant(variantId); }
            }

            document.querySelectorAll('.variant-option').forEach(function (button) {
                button.addEventListener('click', function () {
                    if (button.disabled) {
                        return;
                    }
                    selectVariant(button.dataset.variantId);
                });
            });

            // +/- buttons: increment()/decrement() (inline onclick, defined
            // in main.js) already stepped the input's value by the time this
            // fires, since inline onclick attributes are registered during
            // HTML parsing — before this script runs and adds its own
            // listener on the same click.
            document.querySelectorAll('.counter-btn').forEach(function (button) {
                button.addEventListener('click', function () {
                    applyTierPricing(variants[currentVariantId]);
                });
            });

            // Manual quantity input: stepUp()/stepDown() (used by +/-) don't
            // fire native input/change events, but typing does — this is
            // the one path applyTierPricing() needs a dedicated listener
            // for. Stock is re-clamped here the same way renderStock()
            // already clamps it after a variant switch.
            var counterInput = document.getElementById('counter-btn-counter');
            if (counterInput) {
                counterInput.addEventListener('input', function () {
                    var variant = variants[currentVariantId];
                    if (variant && variant.purchasable) {
                        var typed = parseInt(counterInput.value, 10);
                        if (typed > variant.stock_quantity) {
                            counterInput.value = variant.stock_quantity;
                        }
                    }
                    applyTierPricing(variant);
                });
            }

            // Initial render enhancement — reflects the starting quantity
            // (1) through the exact same helper as every other code path,
            // rather than trusting the server-rendered headline-tier
            // markup to already match it (it does today, since the input
            // starts at 1, but this keeps there being only one source of
            // truth for the calculation).
            applyTierPricing(variants[currentVariantId]);
})();
