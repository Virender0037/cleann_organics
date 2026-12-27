/* Admin panel behaviour: menu, top-bar menus, chart tooltips, confirmations, busy buttons. */
(function () {
  'use strict';
  var body = document.body;
  var toggle = document.querySelector('[data-ap-nav-toggle]');
  var sidebar = document.getElementById('ap-sidebar');
  var small = window.matchMedia('(max-width: 1024px)');

  function navVisible() {
    return small.matches ? body.classList.contains('ap-nav-open') : !body.classList.contains('ap-nav-collapsed');
  }
  function syncToggle() { if (toggle) toggle.setAttribute('aria-expanded', navVisible() ? 'true' : 'false'); }
  function closeNav() {
    if (!body.classList.contains('ap-nav-open')) return;
    body.classList.remove('ap-nav-open');
    syncToggle();
    if (toggle) toggle.focus();
  }

  // Chrome fills saved sign-ins into key and secret fields even with autocomplete="off", and saving would then replace
  // a working key. It leaves read-only fields alone, so these open for typing only when somebody goes to them.
  document.querySelectorAll('[data-no-autofill]').forEach(function (field) {
    var open = function () { field.removeAttribute('readonly'); };
    field.addEventListener('pointerdown', open);
    field.addEventListener('focus', open);
  });

  if (toggle && sidebar) {
    toggle.addEventListener('click', function () {
      if (small.matches) {
        body.classList.add('ap-nav-open');
        var close = sidebar.querySelector('[data-ap-nav-close]');
        if (close) close.focus();
      } else {
        var collapsed = body.classList.toggle('ap-nav-collapsed');
        try { localStorage.setItem('apNavCollapsed', collapsed ? '1' : '0'); } catch (e) { /* private mode */ }
      }
      syncToggle();
    });
    small.addEventListener('change', function () { body.classList.remove('ap-nav-open'); syncToggle(); });
    syncToggle();

    // Keep the current page visible in a long menu, and keep keyboard focus inside the open drawer.
    var active = sidebar.querySelector('.ap-nav__sub .is-active');
    var scroller = sidebar.querySelector('.ap-sidebar__scroll');
    if (active && scroller && active.offsetTop > scroller.clientHeight - 80) scroller.scrollTop = active.offsetTop - scroller.clientHeight / 2;
    sidebar.addEventListener('keydown', function (e) {
      if (e.key !== 'Tab' || !body.classList.contains('ap-nav-open')) return;
      var items = Array.prototype.filter.call(sidebar.querySelectorAll('a, button'), function (el) { return el.offsetParent !== null; });
      var first = items[0], last = items[items.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-ap-nav-close]')) closeNav();

    var group = e.target.closest('[data-ap-nav-group]');
    if (group) {
      var open = group.parentNode.classList.toggle('is-open');
      group.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    document.querySelectorAll('[data-ap-menu][open]').forEach(function (menu) {
      if (!menu.contains(e.target)) menu.open = false;
    });
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    closeNav();
    document.querySelectorAll('[data-ap-menu][open]').forEach(function (menu) { menu.open = false; menu.querySelector('summary').focus(); });
  });

  // Bulk selection: the action only becomes usable once something is ticked.
  document.querySelectorAll('[data-ap-bulk]').forEach(function (form) {
    var items = Array.prototype.slice.call(document.querySelectorAll('[data-ap-bulk-item][form="' + form.id + '"]'));
    var all = document.querySelector('[data-ap-bulk-all]');
    var count = form.querySelector('[data-ap-bulk-count]');
    var actions = form.querySelector('[data-ap-bulk-actions]');
    var total = count.textContent;
    function sync() {
      var n = items.filter(function (i) { return i.checked; }).length;
      count.textContent = n ? n + ' selected' : total;
      actions.hidden = n === 0;
      if (all) { all.checked = n > 0 && n === items.length; all.indeterminate = n > 0 && n < items.length; }
    }
    items.forEach(function (i) { i.addEventListener('change', sync); });
    if (all) all.addEventListener('change', function () { items.forEach(function (i) { i.checked = all.checked; }); sync(); });
    window.addEventListener('pageshow', sync);
    sync();
  });

  // Long edit pages: mark the section being read.
  var sections = document.querySelector('.ap-sections');
  if (sections && 'IntersectionObserver' in window) {
    var links = sections.querySelectorAll('a[href^="#"]');
    var watcher = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        links.forEach(function (a) {
          var on = a.getAttribute('href') === '#' + entry.target.id;
          a.classList.toggle('is-active', on);
          if (on) sections.scrollLeft = a.offsetLeft - 60;
        });
      });
    }, { rootMargin: '-25% 0px -65% 0px' });
    links.forEach(function (a) { var t = document.querySelector(a.getAttribute('href')); if (t) watcher.observe(t); });
  }

  // One tooltip per chart. The same values are in the table under it.
  document.querySelectorAll('[data-ap-chart]').forEach(function (chart) {
    var tip = document.createElement('div');
    tip.className = 'ap-tip';
    tip.hidden = true;
    var value = document.createElement('b'), label = document.createElement('span');
    tip.append(value, label);
    chart.appendChild(tip);
    var on = null;

    function show(slot) {
      if (on) on.classList.remove('is-on');
      on = slot;
      if (!slot) { tip.hidden = true; return; }
      slot.classList.add('is-on');
      value.textContent = slot.dataset.tip;
      label.textContent = slot.dataset.tipLabel;
      tip.hidden = false;
      var box = chart.getBoundingClientRect(), at = slot.getBoundingClientRect(), bar = slot.firstElementChild.getBoundingClientRect();
      var half = tip.offsetWidth / 2;
      tip.style.left = Math.min(Math.max(at.left - box.left + at.width / 2, half), box.width - half) + 'px';
      tip.style.top = Math.max(bar.top - box.top - 8, tip.offsetHeight) + 'px';
    }
    chart.addEventListener('pointermove', function (e) { show(e.target.closest('.ap-chart__slot')); });
    chart.addEventListener('pointerdown', function (e) { show(e.target.closest('.ap-chart__slot')); });
    chart.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') show(null); });
  });

  // <form data-confirm="…"> or <button data-confirm="…">: ask first, in the page's own dialog.
  var dialog = null, pending = null;
  function ask(text, action, run) {
    if (!dialog) {
      dialog = document.createElement('dialog');
      dialog.className = 'ap-confirm';
      dialog.setAttribute('aria-labelledby', 'ap-confirm-text');
      dialog.innerHTML = '<p id="ap-confirm-text"></p><div><button type="button" class="btn btn-light-secondary">Go back</button><button type="button" class="btn"></button></div>';
      document.body.appendChild(dialog);
      var buttons = dialog.querySelectorAll('button');
      buttons[0].addEventListener('click', function () { dialog.close(); });
      buttons[1].addEventListener('click', function () { var go = pending; pending = null; dialog.close(); if (go) go(); });
      dialog.addEventListener('close', function () { pending = null; });
    }
    var button = dialog.querySelectorAll('button')[1];
    var dangerous = /^(delete|remove|cancel)/i.test(action);
    button.className = 'btn ' + (dangerous ? 'btn-danger' : 'btn-primary');
    button.textContent = action;
    dialog.querySelector('p').textContent = text;
    pending = run;
    dialog.showModal();
  }

  document.addEventListener('submit', function (e) {
    var form = e.target, by = e.submitter;
    if (e.defaultPrevented || form.method === 'dialog') return;
    var source = by && by.dataset.confirm ? by : (form.dataset.confirm ? form : null);

    if (source && !form.dataset.confirmed) {
      e.preventDefault();
      var word = (source.dataset.confirm.match(/^(Delete|Remove|Are you sure you want to delete)/i) || [])[0];
      var action = source.dataset.confirmButton || (word ? (/remove/i.test(word) ? 'Remove' : 'Delete') : 'Continue');
      ask(source.dataset.confirm, action, function () {
        form.dataset.confirmed = '1';
        form.requestSubmit(by || undefined);
        delete form.dataset.confirmed;
      });
      return;
    }

    // A second click must not send the same change twice. Downloads and new-tab forms stay usable.
    if (by && form.method === 'post' && !form.target) {
      setTimeout(function () { if (!e.defaultPrevented) { by.setAttribute('aria-busy', 'true'); by.disabled = true; } }, 0);
    }
  });
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    document.querySelectorAll('button[aria-busy="true"]').forEach(function (b) { b.disabled = false; b.removeAttribute('aria-busy'); });
  });

  // Colour scheme: change it at once and save it in the background. Without JavaScript the form does the same.
  var themeForm = document.querySelector('[data-ap-theme-form]');
  if (themeForm && window.fetch) {
    themeForm.addEventListener('submit', function (event) {
      var button = event.submitter;
      if (!button) return;
      event.preventDefault();
      var page = document.documentElement;
      page.setAttribute('data-ap-theme', button.value);
      page.apTheme();
      themeForm.querySelectorAll('button').forEach(function (other) { other.setAttribute('aria-pressed', other === button ? 'true' : 'false'); });
      var data = new FormData(themeForm);
      data.set('theme', button.value);
      fetch(themeForm.action, { method: 'POST', body: data, headers: { Accept: 'application/json' }, credentials: 'same-origin' }).catch(function () { /* applies to this page only */ });
    });
  }

  // Wide tables scroll sideways: then the keyboard must be able to reach them.
  function reachTables() {
    document.querySelectorAll('.table-responsive').forEach(function (box) {
      if (box.scrollWidth > box.clientWidth + 1) {
        box.tabIndex = 0;
        box.setAttribute('role', 'region');
        if (!box.hasAttribute('aria-label')) {
          var card = box.closest('.card');
          var title = card && card.querySelector('h1, h2, h3, h4, h5');
          box.setAttribute('aria-label', (title ? title.textContent.trim() : 'Table') + ', scrolls sideways');
        }
      } else {
        box.removeAttribute('tabindex');
        box.removeAttribute('role');
      }
    });
  }
  reachTables();
  window.addEventListener('resize', reachTables);
})();
