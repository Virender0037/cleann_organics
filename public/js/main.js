/*

Table Contents
==============================
    1. Countdown timer
    2. Stirct Mode
    3. BVSelect Plugin
    4. Loader
    5. Newsletter Modal
    6. Menu
    7. Shopping Cart 
    8. Product Image Change
    9. Cart Quantity
    10. Products Filter
    11. Range Slider
    12. Lightbox Plugin
    13. Swiper Slider
    14. Filter
        14.1    Filter Sidebar
        14.2    Blog Sidebar Filter
        14.3    Shop Sidebar Filter 
    15. Password Show/Hide
    16. Slider
        16.1    Banner Slider
        16.2    Categories Slider
        16.3    Products Slider
        16.4    Gallery Slider
        16.5    Deals Slider
        16.6    Featured Sliders
        16.7    News Slider
        16.8    Testimonial Slider
        16.9    Instagram Slider
        16.10   Brands Slider
        16.11   Member Slider
        16.12   Blog Post Slider

 */

/* 
    1. Countdown timer
======================== */
if (document.getElementById('countdownTwo')) {
  $('#countdownTwo').syotimer({
    year: 2021,
    month: 9,
    day: 30,
    hour: 20,
    minute: 30,
  });
}

if (document.getElementById('countdown')) {
  $('#countdown').syotimer({
    year: 2023,
    month: 9,
    day: 6,
    hour: 20,
    minute: 30,
  });
}

/* 
    2. Stirct Mode
======================== */
('use strict');

/* 
    3. BVSelect Plugin
======================== */
if (document.getElementById('selectbox1')) {
  var demo1 = new BVSelect({
    selector: '#selectbox1',
    searchbox: false,
    offset: false,
    placeholder: 'Eng',
  });
}

if (document.getElementById('selectbox2')) {
  var demo2 = new BVSelect({
    selector: '#selectbox2',
    searchbox: false,
    offset: false,
    placeholder: 'USD',
  });
}

if (document.getElementById('sort')) {
  var demo3 = new BVSelect({
    selector: '#sort',
    searchbox: false,
    offset: false,
    placeholder: 'Latest',
  });
}

if (document.getElementById('country')) {
  var country = new BVSelect({
    selector: '#country',
    searchbox: false,
    offset: false,
    placeholder: 'Select',
  });
}

if (document.getElementById('states')) {
  var states = new BVSelect({
    selector: '#states',
    searchbox: false,
    offset: false,
    placeholder: 'Selects',
  });
}

if (document.getElementById('zip')) {
  var zip = new BVSelect({
    selector: '#zip',
    searchbox: false,
    offset: false,
    placeholder: 'Zip Code',
  });
}

if (document.getElementById('category')) {
  var category = new BVSelect({
    selector: '#category',
    searchbox: false,
    offset: false,
    placeholder: 'Select Catecory',
  });
}

if (document.getElementById('price')) {
  var price = new BVSelect({
    selector: '#price',
    searchbox: false,
    offset: false,
    placeholder: 'Select Price ',
  });
}

if (document.getElementById('rating')) {
  var ratings = new BVSelect({
    selector: '#rating',
    searchbox: false,
    offset: false,
    placeholder: 'Select Rating',
  });
}

if (document.getElementById('sort-by')) {
  var sort = new BVSelect({
    selector: '#sort-by',
    searchbox: false,
    offset: false,
    placeholder: 'Sort by: Latest',
  });
}

if (document.getElementById('number')) {
  var number = new BVSelect({
    selector: '#number',
    searchbox: false,
    offset: false,
    placeholder: 'Show: 16',
  });
}

/* 
    4. Loader 
======================== */
const preloader = document.querySelector('.loader');

window.addEventListener('load', (event) => {
  preloader.style.display = 'none';
});

/* 
    5. Newsletter Modal
======================== */
// Do not show newsletter
let doNotShowNewsletter = document.getElementById('doNotShowNewsletter');

if (doNotShowNewsletter) {
  doNotShowNewsletter.addEventListener('change', (event) => {
    if (event.currentTarget.checked) {
      localStorage.setItem('hide-newsletter', true);
    }
  });
}

// Show Newsletter Modal
newsletterModal = document.getElementById('newsletter');
if (newsletterModal) {
  let newsletter = JSON.parse(localStorage.getItem('hide-newsletter'));

  if (newsletter == false || !newsletter) {
    var newsletterModal = new bootstrap.Modal(newsletterModal);
    newsletterModal.show();
  }
}

/*
    6-7. Off-canvas panels: mobile menu, mini-cart drawer, shop/blog filter sidebar
======================== */
// One controller for every off-canvas panel, so they share one backdrop (body.overlay) and one scroll lock
// (html.panel-lock) that can never get out of step: opening a panel closes the others; each closes from its X, a
// tap on the dimmed backdrop, or Escape; focus returns to the button that opened it. Listeners are delegated
// because cart.js re-renders the drawer (X included) after every add/remove — a listener bound once at page load
// would leave the new X dead and trap the shopper in the drawer.
const body = document.querySelector('body');
const mobileSidebar = document.querySelector('.header__sidebar');
const shoppingCart = document.querySelector('.shopping-cart');

const panels = {
  menu: { el: mobileSidebar, openers: '.header__sidebar-btn', closers: '.header__cross' },
  cart: { el: shoppingCart, openers: '#cart-bag', closers: '.shopping-cart .close' },
  // Account pages: the dashboard nav opened by .filter-icon.
  account: { el: document.querySelector('.dashboard__nav'), openers: '.filter-icon', closers: '[data-panel-close]' },
  // Shop filters (.shop__sidebar) or the blog sidebar (.sidebar) — only one exists on a page.
  filter: { el: document.querySelector('.shop__sidebar') || document.querySelector('.sidebar'), openers: '[data-panel-open="filter"], button.filter', closers: '[data-panel-close]' },
};
let panelOpener = null;

function openPanel(name, opener) {
  const panel = panels[name];
  if (!panel || !panel.el) {
    return;
  }
  Object.keys(panels).forEach(function (other) {
    if (other !== name && panels[other].el) {
      panels[other].el.classList.remove('active');
    }
  });
  panel.el.classList.add('active');
  body.classList.add('overlay');
  document.documentElement.classList.add('panel-lock');
  panelOpener = opener || null;
  if (opener) {
    opener.setAttribute('aria-expanded', 'true');
  }
}

function closePanels(restoreFocus) {
  let wasOpen = false;
  Object.keys(panels).forEach(function (name) {
    if (panels[name].el && panels[name].el.classList.contains('active')) {
      panels[name].el.classList.remove('active');
      wasOpen = true;
    }
  });
  body.classList.remove('overlay');
  document.documentElement.classList.remove('panel-lock');
  document.querySelectorAll('[aria-expanded="true"][data-panel-open], .header__sidebar-btn[aria-expanded="true"]').forEach(function (btn) {
    btn.setAttribute('aria-expanded', 'false');
  });
  if (wasOpen && restoreFocus && panelOpener && typeof panelOpener.focus === 'function') {
    panelOpener.focus();
  }
  panelOpener = null;
}

function activePanel() {
  return Object.keys(panels).find(function (name) {
    return panels[name].el && panels[name].el.classList.contains('active');
  });
}

// Kept for older inline callers: closes the drawer only when it is the open panel.
function closeShoppingCart() {
  if (activePanel() === 'cart') {
    closePanels(true);
  }
}

document.addEventListener('click', function (event) {
  const open = activePanel();

  // An opener toggles its own panel (the blog's filter tab sits inside its sidebar, so it both opens and closes it).
  for (const name of Object.keys(panels)) {
    const opener = event.target.closest(panels[name].openers);
    if (opener && panels[name].el) {
      event.preventDefault();
      if (open === name) {
        closePanels(true);
      } else {
        openPanel(name, name === 'cart' ? opener.querySelector('.cart-bag') || opener : opener);
      }
      return;
    }
  }

  if (!open) {
    return;
  }

  // The X (or a [data-panel-close] button), or a tap on the dimmed backdrop outside the panel.
  if (event.target.closest('.shopping-cart .close') || event.target.closest(panels[open].closers) || !panels[open].el.contains(event.target)) {
    closePanels(true);
  }
});

document.addEventListener('keydown', function (event) {
  if (event.key === 'Escape' && activePanel()) {
    closePanels(true);
  }
});

// Back/forward cache: the browser restores the page exactly as it was left — a panel still open over the page and a
// header cart badge/drawer from before the shopper added something elsewhere. Reset the panels and re-read the cart.
window.addEventListener('pageshow', function (event) {
  if (!event.persisted) {
    return;
  }
  closePanels(false);
  if (!shoppingCart || !shoppingCart.dataset.refreshUrl || !window.fetch) {
    return;
  }
  fetch(shoppingCart.dataset.refreshUrl, {
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    credentials: 'same-origin',
    cache: 'no-store',
  })
    .then(function (response) {
      return response.ok ? response.json() : null;
    })
    .then(function (data) {
      if (!data) {
        return;
      }
      const countEl = document.getElementById('mini-cart-count');
      const subtotalEl = document.getElementById('mini-cart-subtotal');
      if (countEl) {
        countEl.textContent = data.itemCount;
      }
      if (subtotalEl) {
        subtotalEl.textContent = '₹' + Number(data.subtotal).toFixed(2);
      }
      if (typeof data.miniCartHtml === 'string') {
        shoppingCart.innerHTML = data.miniCartHtml;
      }
    })
    .catch(function () {});
});

var navMenu = [].slice.call(
  document.querySelectorAll('.header__mobile-menu-item')
);

for (var y = 0; y < navMenu.length; y++) {
  navMenu[y].addEventListener('click', function () {
    menuClick(this);
  });
}

function menuClick(current) {
  const active = current.classList.contains('active');
  navMenu.forEach((el) => el.classList.remove('active'));
  if (active) {
    current.classList.remove('active');
  } else {
    current.classList.add('active');
  }
}

// 8. Product Image Change
// Guarded: some pages (e.g. Contact) don't load jQuery, and the bare call threw and stopped everything below.
if (window.jQuery) {
  $galleryItem = $('.gallery-item');
  $galleryItem.on('click', function () {
    $('.gallery-item.active').removeClass('active');
    $(this).addClass('active');
    let element = $(this).find('img');
    if (element) {
      let imgSource = element.attr('src');

      $('.product-main-image').attr('src', imgSource);
    }
  });
}

/* 
    9. Cart Quantity
======================== */
function increment() {
  document.getElementById('counter-btn-counter').stepUp();
}

function decrement() {
  document.getElementById('counter-btn-counter').stepDown();
}

/* 
    10. Products Filter
======================== */
const filterToggle = document.querySelector('#filter');
if (filterToggle) {
  filterToggle.addEventListener('click', function () {
    const sidebar = document.querySelector('.shop-content .col-lg-3');
    const productGallery = document.querySelector('.shop-content .col-lg-9');
    const column = document.querySelectorAll('.custom-col');
    const productContent = document.querySelectorAll(
      '.shop__product-items .col-md-6'
    );

    sidebar.classList.toggle('d-none');
    productGallery.classList.toggle('col-lg-12');
    column.forEach((item) => {
      if(item.classList.contains('col-xl-6')){
        item.classList.remove("col-xl-6");
		    item.classList.add("col-xl-4");
      }
      else if (item.classList.contains("col-xl-4")) {
			item.classList.remove("col-xl-4");
			item.classList.add("col-xl-6");
		}
      
    }) 

    // it's will be on 4 column
    productContent.forEach((item) => {
      if (item.classList.contains('col-xl-4')) {
        item.classList.add('col-xl-3');
        item.classList.remove('col-xl-4');
      } else if (item.classList.contains('col-xl-3')) {
        item.classList.add('col-xl-4');
        item.classList.remove('col-xl-3');
      }
    });
  });
}

// Shop/blog filter sidebars (button.filter) open through the panel controller in section 6-7.

/* 
    11. Range Slider
======================== */
var range = document.getElementById('priceRangeSlider');

if (range) {
  // data-min/data-max/data-start-min/data-start-max (set by shop.blade.php
  // from real catalog prices) drive the slider when present; falls back to
  // the original hardcoded demo values otherwise so nothing else using
  // this element without those attributes changes behavior.
  var sliderMin = range.dataset.min !== undefined ? parseFloat(range.dataset.min) : 0;
  var sliderMax = range.dataset.max !== undefined ? parseFloat(range.dataset.max) : 1500;
  var sliderStartMin = range.dataset.startMin !== undefined ? parseFloat(range.dataset.startMin) : 20;
  var sliderStartMax = range.dataset.startMax !== undefined ? parseFloat(range.dataset.startMax) : 80;

  noUiSlider.create(range, {
    start: [sliderStartMin, sliderStartMax],
    connect: true,
    range: {
      min: sliderMin,
      max: sliderMax,
    },
    // Whole rupees; the shop page shows the chosen range as a ₹ readout under the track (tooltips overlapped
    // each other whenever the two handles were close).
    step: 1,
    tooltips: false,
  });
}

/* 
    12. Lightbox Plugin
======================== */
if (document.getElementsByClassName('venobox')[0]) {
  $('.venobox').venobox({
    spinner: 'cube-grid',
  });
}

/* 
    13. Swiper Slider
======================== */
// Checkout/account pages do not load the Swiper library; without this guard the error here stopped every
// handler below (order-history filter, sidebar toggles, password show/hide) from being bound.
if (typeof Swiper !== 'undefined') {
  var swiper = new Swiper('.mySwiper', {
    spaceBetween: 10,
    slidesPerView: 4,
    freeMode: true,
    watchSlidesVisibility: true,
    watchSlidesProgress: true,
  });

  var swiper2 = new Swiper('.mySwiper2', {
    spaceBetween: 10,
    direction: 'vertical',
    navigation: {
      nextEl: '.swiper-button-next',
      prevEl: '.swiper-button-prev',
    },
    thumbs: {
      swiper: swiper,
    },
  });
}

/* 
    14. Filter 
======================== */
// 14.1    Account (dashboard) nav: handled by the panel controller in section 6-7.
// 14.2 / 14.3  Blog and shop filter sidebars: handled by the panel controller in section 6-7.


/* 
    15. Password Show/Hide
======================== */
function showPassword(id, el) {
  let x = document.getElementById(id);
  if (x.type === 'password') {
    x.type = 'text';
    el.innerHTML =
      '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-eye-off"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg> ';
  } else {
    x.type = 'password';
    el.innerHTML =
      '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-eye"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
  }
}

/* 
    16. Slider
======================== */
// 16.1    Banner Slider
// Same guard as section 13: pages without the Swiper library (checkout, account, order pages) skip the sliders.
if (typeof Swiper !== 'undefined') {
var bannerOne = new Swiper('.banner-slider--one', {
  spaceBetween: 15,
  loop: true,
  loopFillGroupWithBlank: true,
  effect: 'fade',
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
  },
});

var bannerTwo = new Swiper('.banner-slider--02', {
  spaceBetween: 15,
  loop: true,
  loopFillGroupWithBlank: true,
  effect: 'fade',
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
  },
});

var bannerThree = new Swiper('.banner-slider--03', {
  spaceBetween: 15,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
  },
});

var bannerFour = new Swiper('.banner-slider--04', {
  spaceBetween: 15,
  loop: true,
  loopFillGroupWithBlank: true,
  effect: 'fade',
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
  },
  navigation: {
    nextEl: ' .swiper-button--next',
    prevEl: ' .swiper-button--prev',
  },
});

var bannerFive = new Swiper('.banner-slider--05', {
  spaceBetween: 15,
  loop: true,
  loopFillGroupWithBlank: true,
  effect: 'fade',
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
  },
  navigation: {
    nextEl: ' .swiper-button--next',
    prevEl: ' .swiper-button--prev',
  },
});

// 16.2    Categories Slider
var categories = new Swiper('.popular-categories--slider', {
  slidesPerView: 1,
  spaceBetween: 0,
  loop: true,
  loopFillGroupWithBlank: true,

  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },

  pagination: {
    el: '.swiper-pagination',
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    575: {
      slidesPerView: 2,
      spaceBetween: 15,
    },
  },
});

var categoryTwo = new Swiper('.category--top-slider--two', {
  spaceBetween: 24,
  loop: true,
  loopFillGroupWithBlank: true,

  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },

  pagination: {
    el: '.swiper-pagination',
    dynamicBullets: true,
  },
  navigation: {
    nextEl: ' .swiper-button--next',
    prevEl: ' .swiper-button--prev',
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
      spaceBetween: 15,
    },
    575: {
      slidesPerView: 2,
    },
    767: {
      slidesPerView: 3,
    },
    992: {
      slidesPerView: 4,
    },
    1200: {
      slidesPerView: 6,
      spaceBetween: 24,
    },
  },
});

// 16.3    Products Slider
var products = new Swiper('.popular-products--slider', {
  slidesPerView: 'auto',
  autoHeight: true,
  spaceBetween: 15,
  loop: true,
  loopFillGroupWithBlank: true,

  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },

  pagination: {
    el: '.swiper-pagination',
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    575: {
      slidesPerView: 2,
    },
  },
});

var productsTwo = new Swiper('.newest-products-slider--one', {
  spaceBetween: 22,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    480: {
      slidesPerView: 2,
    },
    768: {
      slidesPerView: 3,
    },
    1200: {
      slidesPerView: 5,
    },
  },
});

var productsContent = new Swiper('.our-products__content-slider', {
  spaceBetween: 24,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    575: {
      slidesPerView: 2,
    },
  },
});

var productsContentOne = new Swiper('.our-products__content-slider-one', {
  spaceBetween: 24,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    575: {
      slidesPerView: 2,
    },
  },
});

var productsContentTwo = new Swiper('.our-products__content-slider-two', {
  spaceBetween: 24,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    575: {
      slidesPerView: 2,
    },
  },
});

var productsContentThree = new Swiper('.our-products__content-slider-three', {
  spaceBetween: 24,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    575: {
      slidesPerView: 2,
    },
  },
});

var productsContentFour = new Swiper('.our-products__content-slider-four', {
  spaceBetween: 24,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    575: {
      slidesPerView: 2,
    },
  },
});

// 16.4    Gallery Slider
var productViewThumbs = new Swiper(".gallery-items-slider", {
	centeredSlides: true,
	slidesPerView: 4,
	loop: true,
	autoHeight: false,
	direction: "vertical",
	spaceBetween: 24,
	navigation: {
		nextEl: ".gallery-next-item",
		prevEl: ".gallery-prev-item",
	},
	breakpoints: {
		0: {
			slidesPerView: 2,
			centeredSlides: false,
			direction: "horizontal",
			spaceBetween: 10,
		},
		570: {
			slidesPerView: 4,
			centeredSlides: false,
			direction: "horizontal",
			spaceBetween: 24,
		},
		992: {
			slidesPerView: 4,
			centeredSlides: false,
			direction: "vertical",
			spaceBetween: 24,
		},
	},
});

var galleryThumbs = new Swiper('.gallery-thumbs', {
  centeredSlides: true,
  centeredSlidesBounds: true,
  slidesPerView: 4,
  watchOverflow: true,
  watchSlidesVisibility: true,
  watchSlidesProgress: true,
  direction: 'vertical',
  breakpoints: {
    0: {
      slidesPerView: 3,
    },
    768: {
      slidesPerView: 4,
    },
  },
});

var galleryMain = new Swiper('.gallery-main', {
  watchOverflow: true,
  watchSlidesVisibility: true,
  watchSlidesProgress: true,
  preventInteractionOnTransition: true,
  navigation: {
    nextEl: '.swiper-button-next-item',
    prevEl: '.swiper-button-prev-item',
  },
  effect: 'fade',
  fadeEffect: {
    crossFade: true,
  },
  thumbs: {
    swiper: galleryThumbs,
  },
});

var productViewThumbs = new Swiper('.gallery-thumbs-slider', {
  centeredSlides: true,
  centeredSlidesBounds: true,
  slidesPerView: 4,
  watchOverflow: true,
  watchSlidesVisibility: true,
  watchSlidesProgress: true,
  direction: 'vertical',
  breakpoints: {
    0: {
      slidesPerView: 3,
    },
    992: {
      slidesPerView: 4,
    },
  },
});

var productViewGallery = new Swiper('.gallery-main-slider', {
  watchOverflow: true,
  watchSlidesVisibility: true,
  watchSlidesProgress: true,
  preventInteractionOnTransition: true,
  navigation: {
    nextEl: '.swiper-button-next-item',
    prevEl: '.swiper-button-prev-item',
  },
  effect: 'fade',
  fadeEffect: {
    crossFade: true,
  },
  thumbs: {
    swiper: productViewThumbs,
  },
});

// 16.5    Deals Slider
var deals = new Swiper('.deals-products--slider', {
  slidesPerView: 'auto',
  autoHeight: true,
  // centeredSlides: true,
  spaceBetween: 15,
  loop: true,
  loopFillGroupWithBlank: true,

  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },

  pagination: {
    el: '.swiper-pagination',
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
  },
});

// 16.6    Featured Sliders
var featured = new Swiper('.featured-slider--one', {
  spaceBetween: 0,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    480: {
      slidesPerView: 2,
    },
    768: {
      slidesPerView: 3,
    },
    1200: {
      slidesPerView: 5,
    },
  },
});

var featuredFive = new Swiper('.featured-slider--five', {
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
      spaceBetween: 15,
    },
    480: {
      slidesPerView: 2,
    },
    768: {
      slidesPerView: 3,
    },
    1201: {
      slidesPerView: 4,
      spaceBetween: 24,
    },
  },
});

var featured = new Swiper('.related-slider--one', {
  spaceBetween: 24,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
    },
    480: {
      slidesPerView: 2,
    },
    768: {
      slidesPerView: 3,
    },
    1200: {
      slidesPerView: 4,
    },
  },
});

var featured = new Swiper('.our-feature--slider', {
  spaceBetween: 24,
  loop: true,
  loopFillGroupWithBlank: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  // centeredSlides: true,
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
      spaceBetween: 24,
    },
  },
});

// 16.7    News Slider
var news = new Swiper(".news-slider--one", {
	spaceBetween: 24,
	loop: true,
	loopFillGroupWithBlank: true,
	// autoplay: {
	// 	delay: 4000,
	// 	disableOnInteraction: false,
	// },
	pagination: {
		el: ".swiper-pagination",
		clickable: true,
		dynamicBullets: true,
	},
	navigation: {
		nextEl: ".news-slider-next",
		prevEl: ".news-slider-prev",
	},
	// Swiper's a11y module overwrites a nav button's aria-label with its own
	// default ("Previous slide"/"Next slide") on init, so the meaningful
	// label has to be set here rather than left on the button markup.
	a11y: {
		prevSlideMessage: "Previous news articles",
		nextSlideMessage: "Next news articles",
	},
	breakpoints: {
		0: {
			slidesPerView: 1,
			spaceBetween: 12,
		},
		768: {
			slidesPerView: 2,
		},
		1200: {
			slidesPerView: 3,
		},
	},
});

// 16.8    Testimonial Slider
var testimonialOne = new Swiper('.testimonial-slider--one', {
  loop: true,
  loopFillGroupWithBlank: true,
  autoHeight: true,
  slidesPerView: 1,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  navigation: {
    nextEl: ' .swiper-button--next',
    prevEl: ' .swiper-button--prev',
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
      spaceBetween: 12,
      centeredSlides: false,
    },
    768: {
      slidesPerView: 2,
      spaceBetween: 12,
    },
    1200: {
      slidesPerView: 3,
      spaceBetween: 24,
      centeredSlides: true,
    },
  },
});

var testimonialThree = new Swiper('.testimonial-slider--three', {
  loop: true,
  loopFillGroupWithBlank: true,
  autoHeight: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  navigation: {
    nextEl: ' .swiper-button--next',
    prevEl: ' .swiper-button--prev',
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
      spaceBetween: 12,
    },
    768: {
      slidesPerView: 2,
    },
    1200: {
      slidesPerView: 3,
      spaceBetween: 24,
    },
  },
});

// 16.9    Instagram Slider
var insta = new Swiper('.instagram-slider--one', {
  slidesPerView: 6,
  loop: true,
  loopFillGroupWithBlank: true,
  autoHeight: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
      spaceBetween: 12,
    },
    575: {
      slidesPerView: 2,
    },
    768: {
      slidesPerView: 3,
    },
    992: {
      slidesPerView: 4,
    },
    1201: {
      slidesPerView: 6,
      spaceBetween: 24,
    },
  },
});

// 16.10   Brands Slider
var brandsName = new Swiper('.brand-name-slide--one', {
  loop: true,
  loopFillGroupWithBlank: true,
  autoHeight: true,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
      spaceBetween: 12,
    },
    420: {
      slidesPerView: 3,
      spaceBetween: 12,
    },

    768: {
      slidesPerView: 4,
    },
    1200: {
      slidesPerView: 6,
      spaceBetween: 24,
    },
  },
});

// 16.11   Member Slider
var memebers = new Swiper('.members-slider--one', {
  loop: true,
  loopFillGroupWithBlank: true,
  slidesPerView: 4,
  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
  navigation: {
    nextEl: ' .arrows__btn-next ',
    prevEl: ' .arrows__btn-prev',
  },
  breakpoints: {
    0: {
      slidesPerView: 1,
      spaceBetween: 15,
    },
    768: {
      slidesPerView: 2,
    },
    1201: {
      slidesPerView: 4,
      spaceBetween: 24,
    },
  },
});

// 16.12   Blog Post Slider
var blogs = new Swiper('.blog-list--slider', {
  spaceBetween: 15,
  loop: true,
  loopFillGroupWithBlank: true,

  autoplay: {
    delay: 4000,
    disableOnInteraction: false,
  },
  pagination: {
    el: '.swiper-pagination',
    clickable: true,
    dynamicBullets: true,
  },
});


} // end: typeof Swiper guard

// upload image
function readURL(input) {
	if (input.files && input.files[0]) {
		var reader = new FileReader();
		reader.onload = function (e) {
			$("#imagePreview").css(
				"background-image",
				"url(" + e.target.result + ")"
			);
			$("#imagePreview").hide();
			$("#imagePreview").fadeIn(650);
		};
		reader.readAsDataURL(input.files[0]);
	}
}
$("#imageUpload").change(function () {
	readURL(this);
});