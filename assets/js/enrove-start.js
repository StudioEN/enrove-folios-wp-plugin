// ── All Folios: open the row of examples out, or back into a row ───────────
// Opened out it takes the list's place (enrove-main.css).
(function () {
  var row = document.querySelector('[data-enrove-start-row]');
  if (!row) return;

  var toggle = row.querySelector('[data-enrove-start-toggle]');
  var grid = row.querySelector('.g-start__grid');

  var label = toggle.querySelector('span');
  var cards = Array.prototype.slice.call(grid.querySelectorAll('.g-start__card'));
  var isOpen = false;
  var transition = null;

  // Nothing to show where the whole row fits.
  function update() {
    toggle.hidden = !isOpen && grid.scrollWidth <= grid.clientWidth;
    label.textContent = toggle.getAttribute(isOpen ? 'data-less' : 'data-more');
  }

  function apply() {
    row.classList.toggle('is-open', isOpen);
    update();
  }

  // The cards in the top row whether it is open or closed, and whole in both:
  // these go from one size to the other. A card that has to change rows would
  // cross the others, and one cut off by the row's end would be drawn whole, over
  // the panel's edge, so those fade instead.
  function getStaying() {
    var wasOpen = row.classList.contains('is-open');
    var scrolled = grid.scrollLeft;

    row.classList.remove('is-open');
    if (!wasOpen) grid.scrollLeft = scrolled;
    var view = grid.getBoundingClientRect();
    var whole = cards.filter(function (card) {
      var box = card.getBoundingClientRect();
      return box.left >= view.left && box.right <= view.right;
    });

    row.classList.add('is-open');
    var top = cards[0].getBoundingClientRect().top;
    var staying = whole.filter(function (card) {
      return card.getBoundingClientRect().top === top;
    });

    row.classList.toggle('is-open', wasOpen);
    if (!wasOpen) grid.scrollLeft = scrolled;
    return staying;
  }

  // Names pair a card's picture and its title before and after. They are there
  // only while it runs, as a name makes a stacking context.
  function nameCards(named) {
    cards.forEach(function (card, i) {
      var isNamed = named.indexOf(card) !== -1;
      var image = card.querySelector('.g-start__image');
      var name = card.querySelector('.g-start__name');
      image.style.viewTransitionName = isNamed ? 'g-start-image-' + i : '';
      image.style.viewTransitionClass = isNamed ? 'g-start-card' : '';
      name.style.viewTransitionName = isNamed ? 'g-start-name-' + i : '';
      name.style.viewTransitionClass = isNamed ? 'g-start-card g-start-name' : '';
    });
  }

  toggle.addEventListener('click', function () {
    isOpen = !isOpen;

    if (!document.startViewTransition || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      apply();
      return;
    }

    var root = document.documentElement;
    nameCards(getStaying());
    root.classList.add('is-start-moving');
    var running = document.startViewTransition(apply);
    transition = running;
    // Pressed again before it is done, it ends there and the next one starts.
    running.ready.catch(function () {});
    running.finished.finally(function () {
      if (transition !== running) return;
      transition = null;
      root.classList.remove('is-start-moving');
      nameCards([]);
    });
  });
  new ResizeObserver(update).observe(grid);
})();

// ── All Folios: What do you want to make? ──────────────────────────────────
// A choice opens its finished example over the whole screen, with what there is
// to know about it in a panel on the right. Nothing is made until Create draft.
// The markup is Pages\Start's; this shows the chosen one's panel, its pages as
// tabs, and points the frame and the form at it.
(function () {
  var overlay = document.getElementById('g-start-preview');
  if (!overlay || typeof window.enroveDialog !== 'function') return;

  var tabs = overlay.querySelector('[data-enrove-start-pages]');
  var stage = overlay.querySelector('[data-enrove-start-stage]');
  var frame = stage.querySelector('iframe');
  var info = document.getElementById('g-start-preview-info');
  var infoBody = info.querySelector('.g-start-preview__body');
  var infoToggle = overlay.querySelector('[data-enrove-start-info]');
  var form = document.getElementById('g-start-create');
  var createButtons = overlay.querySelectorAll('[data-enrove-start-create]');
  var barCreate = overlay.querySelector('.g-start-preview__create');
  var createText = barCreate.textContent;
  var isSubmitting = false;

  var panel = null;

  // Kept from one example to the next, until the page is left.
  var isInfoOpen = window.matchMedia('(min-width: 960px)').matches;

  var dialog = window.enroveDialog(overlay, {
    onClose: function () {
      stage.classList.remove('is-loading');
      frame.contentWindow.location.replace('about:blank');
    },
  });

  function getThemeSelect() {
    return panel.querySelector('[data-enrove-start-theme]');
  }

  // A folio theme's ID, or the WordPress theme chosen in the panel.
  function getThemeId() {
    var select = getThemeSelect();
    return select ? select.value : panel.getAttribute('data-enrove-start-panel');
  }

  function markTab(page) {
    Array.prototype.forEach.call(tabs.children, function (tab, index) {
      var isCurrent = index === page;
      tab.classList.toggle('is-active', isCurrent);
      if (isCurrent) {
        tab.setAttribute('aria-current', 'page');
        tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
      } else {
        tab.removeAttribute('aria-current');
      }
    });
  }

  function getCurrentPage() {
    return Math.max(0, Array.prototype.findIndex.call(tabs.children, function (tab) {
      return tab.classList.contains('is-active');
    }));
  }

  function load(page) {
    markTab(page);
    stage.classList.add('is-loading');
    // replace(), so that Back leaves the screen and not page after page of it.
    frame.contentWindow.location.replace(overlay.getAttribute('data-url') + '?' + new URLSearchParams({
      enrove_theme_preview: getThemeId(),
      enrove_preview_view: panel.getAttribute('data-view'),
      enrove_preview_page: page,
      _wpnonce: overlay.getAttribute('data-nonce'),
    }));
  }

  function showInfo(isOpen) {
    isInfoOpen = isOpen;
    overlay.classList.toggle('is-info-closed', !isOpen);
    infoToggle.setAttribute('aria-expanded', String(isOpen));
  }

  // Before anything is open, so that the panel is in its place from the start.
  showInfo(isInfoOpen);

  function open(key) {
    Array.prototype.forEach.call(infoBody.children, function (each) {
      each.hidden = each.getAttribute('data-enrove-start-panel') !== key;
      if (!each.hidden) panel = each;
    });

    overlay.setAttribute('aria-label', panel.getAttribute('data-title'));
    tabs.textContent = '';
    JSON.parse(panel.getAttribute('data-pages')).forEach(function (title, index) {
      var tab = document.createElement('button');
      tab.type = 'button';
      tab.className = 'g-tpp-tab';
      tab.textContent = title;
      tab.addEventListener('click', function () { load(index); });
      tabs.appendChild(tab);
    });

    dialog.open();
    infoBody.scrollTop = 0;
    load(0);
  }

  document.addEventListener('click', function (e) {
    var card = e.target.closest('[data-enrove-start]');
    if (card) open(card.getAttribute('data-enrove-start'));
  });

  // The example's own menu leads to its other pages, and its Escape is ours.
  frame.addEventListener('load', function () {
    var view = frame.contentWindow;
    if (!dialog.isOpen() || view.location.href === 'about:blank') return;

    stage.classList.remove('is-loading');
    markTab(parseInt(new URLSearchParams(view.location.search).get('enrove_preview_page'), 10) || 0);
    view.document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !e.defaultPrevented) dialog.close();
    });
  });

  infoToggle.addEventListener('click', function () { showInfo(!isInfoOpen); });
  overlay.querySelector('[data-enrove-start-close]').addEventListener('click', dialog.close);

  info.addEventListener('change', function (e) {
    if (e.target.matches('[data-enrove-start-theme]')) load(getCurrentPage());
  });

  form.addEventListener('submit', function (e) {
    if (isSubmitting) {
      e.preventDefault();
      return;
    }
    isSubmitting = true;
    form.elements.themeId.value = getThemeId();
    form.elements.starter.value = getThemeSelect() ? panel.getAttribute('data-enrove-start-panel') : '';
    setBusy(true);
  });

  function setBusy(isBusy) {
    var busyText = form.querySelector('[data-busy]').getAttribute('data-busy');
    Array.prototype.forEach.call(createButtons, function (button) {
      button.setAttribute('aria-disabled', String(isBusy));
      button.textContent = isBusy ? busyText : createText;
    });
  }

  // Back from the new folio, with the page as it was left.
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    isSubmitting = false;
    setBusy(false);
  });
})();
