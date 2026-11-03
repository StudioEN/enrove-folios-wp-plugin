// ── Add a font (Settings → Fonts) ──────────────────────────────────────────
// Drives the server-rendered dialog (Enrove\Pages\Font_Dialog::render()).
// Screen one finds a family in the index the plugin ships, searched here in
// the browser, so typing sends nothing anywhere. Screen two chooses its
// styles; Add sends one request to this site, which checks the family again
// and downloads it. On Settings the page reloads to list the new font, and
// the server has queued the message for it. Elsewhere the dialog closes,
// shows the message as a toast, and announces the font with an
// `enrove:font-added` event on the button that opened it.
(function () {
  var modal = document.getElementById('g-font-modal');
  var cfg = window.ENROVE_FONTS;
  if (!modal || !cfg || typeof window.enroveDialog !== 'function') return;

  var t = cfg.i18n;
  var title = modal.querySelector('[data-enrove-font-title]');
  var findScreen = modal.querySelector('[data-enrove-font-find]');
  var stylesScreen = modal.querySelector('[data-enrove-font-styles]');
  var search = modal.querySelector('[data-enrove-font-search]');
  var list = modal.querySelector('[data-enrove-font-results]');
  var empty = modal.querySelector('[data-enrove-font-empty]');
  var count = modal.querySelector('[data-enrove-font-count]');
  var meta = modal.querySelector('[data-enrove-font-meta]');
  var status = modal.querySelector('[data-enrove-font-status]');
  var submit = modal.querySelector('[data-enrove-font-submit]');
  var back = modal.querySelector('[data-enrove-font-back]');

  // How many matches the list shows. A name narrows it to a few long before
  // this; it only stops a single letter listing hundreds.
  var LIMIT = 40;

  var families = null;
  var loading = null;
  var taken = {};
  var results = [];
  var active = -1;
  var chosen = null;
  var busy = false;
  var opener = null;

  (cfg.taken || []).forEach(function (name) {
    taken[name] = true;
  });

  var dialog = window.enroveDialog(modal, {
    body: '.g-font-add__body',
    // A download under way finishes either way; the dialog stays to report it.
    canEscape: function () { return !busy; },
  });

  function format(text) {
    var args = Array.prototype.slice.call(arguments, 1);
    var next = 0;
    return String(text).replace(/%(?:(\d)\$)?s/g, function (match, position) {
      var value = position ? args[Number(position) - 1] : args[next++];
      return value === undefined ? '' : String(value);
    });
  }

  function normalize(name) {
    return String(name).toLowerCase().replace(/\s+/g, ' ').trim();
  }

  // 'Space Grotesk', 'space-grotesk' and 'spacegrotesk' all find one family.
  function squash(name) {
    return normalize(name).replace(/[\s._-]+/g, '');
  }

  // ── The index ──────────────────────────────────────────────────────────

  function load() {
    if (families) return Promise.resolve(families);
    if (loading) return loading;

    count.textContent = t.loading;
    loading = fetch(cfg.indexUrl, { credentials: 'same-origin' })
      .then(function (response) {
        if (!response.ok) throw new Error('index');
        return response.json();
      })
      .then(function (index) {
        families = (index.families || []).map(function (row) {
          return {
            name: String(row[0]),
            category: String(row[1]),
            styles: (row[2] || []).map(String),
            normal: normalize(row[0]),
            squashed: squash(row[0]),
          };
        });
        count.textContent = format(t.count, families.length.toLocaleString());
        return families;
      })
      .catch(function () {
        loading = null;
        count.textContent = t.loadFailed;
        return null;
      });

    return loading;
  }

  // Exact first, then names that start with it, then a later word that
  // does, then anywhere; alphabetical within each.
  function find(query) {
    var wanted = normalize(query);
    var flat = squash(query);
    if (!flat || !families) return [];

    var ranked = [];
    families.forEach(function (family) {
      var rank = -1;
      if (family.normal === wanted || family.squashed === flat) rank = 0;
      else if (family.normal.indexOf(wanted) === 0 || family.squashed.indexOf(flat) === 0) rank = 1;
      else if ((' ' + family.normal).indexOf(' ' + wanted) !== -1) rank = 2;
      else if (family.squashed.indexOf(flat) !== -1) rank = 3;
      if (rank !== -1) ranked.push([rank, family]);
    });

    ranked.sort(function (a, b) {
      return a[0] - b[0] || a[1].name.localeCompare(b[1].name);
    });

    return ranked.slice(0, LIMIT).map(function (pair) { return pair[1]; });
  }

  function isTaken(family) {
    return !!taken[family.normal];
  }

  function describe(family) {
    var styles = family.styles.length === 1 ? t.oneStyle : format(t.styleCount, family.styles.length);
    return format(t.meta, t.categories[family.category] || family.category, styles);
  }

  // ── Screen one: find ───────────────────────────────────────────────────

  function render() {
    var query = search.value;
    results = find(query);
    active = -1;
    list.textContent = '';

    results.forEach(function (family, index) {
      var item = document.createElement('li');
      item.id = 'g-font-result-' + index;
      item.className = 'g-font-add__result';
      item.setAttribute('role', 'option');
      item.setAttribute('aria-selected', 'false');
      item.setAttribute('data-index', String(index));

      var name = document.createElement('span');
      name.className = 'g-font-add__name';
      name.textContent = family.name;
      item.appendChild(name);

      var detail = document.createElement('span');
      detail.className = 'g-font-add__detail';
      detail.textContent = describe(family);
      item.appendChild(detail);

      // Shown, settled, not pickable: the font picker already has it.
      if (isTaken(family)) {
        item.classList.add('is-held');
        item.setAttribute('aria-disabled', 'true');
        var held = document.createElement('span');
        held.className = 'g-font-add__held';
        held.textContent = t.taken;
        item.appendChild(held);
      }

      list.appendChild(item);
    });

    var hasQuery = squash(query) !== '';
    empty.hidden = results.length > 0;
    empty.textContent = hasQuery && families ? format(t.noMatch, query.trim()) : t.hint;
    search.setAttribute('aria-expanded', results.length ? 'true' : 'false');
    search.removeAttribute('aria-activedescendant');
  }

  function setActive(index) {
    var items = list.children;
    if (active !== -1 && items[active]) {
      items[active].classList.remove('is-active');
      items[active].setAttribute('aria-selected', 'false');
    }

    active = index;
    if (index === -1 || !items[index]) {
      search.removeAttribute('aria-activedescendant');
      return;
    }

    items[index].classList.add('is-active');
    items[index].setAttribute('aria-selected', 'true');
    search.setAttribute('aria-activedescendant', items[index].id);
    items[index].scrollIntoView({ block: 'nearest' });
  }

  function choose(index) {
    var family = results[index];
    if (!family || isTaken(family)) return;
    chosen = family;
    showStyles();
  }

  search.addEventListener('input', function () {
    if (families) {
      render();
    } else {
      load().then(render);
    }
  });

  search.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (!results.length) return;
      e.preventDefault();
      var step = e.key === 'ArrowDown' ? 1 : -1;
      var next = active === -1 ? (step === 1 ? 0 : results.length - 1) : active + step;
      setActive(Math.max(0, Math.min(results.length - 1, next)));
    } else if (e.key === 'Enter') {
      e.preventDefault();
      // Enter on the one obvious answer picks it without arrowing to it.
      choose(active !== -1 ? active : (results.length === 1 || (results[0] && results[0].normal === normalize(search.value)) ? 0 : -1));
    }
  });

  list.addEventListener('click', function (e) {
    var item = e.target instanceof Element ? e.target.closest('.g-font-add__result') : null;
    if (item) choose(Number(item.getAttribute('data-index')));
  });

  list.addEventListener('mousemove', function (e) {
    var item = e.target instanceof Element ? e.target.closest('.g-font-add__result') : null;
    if (item && Number(item.getAttribute('data-index')) !== active) setActive(Number(item.getAttribute('data-index')));
  });

  // ── Screen two: styles ─────────────────────────────────────────────────

  // The upright (or, in a family with none, the italic) nearest each weight.
  function defaults(styles) {
    var uprights = styles.filter(function (style) { return style.slice(-1) !== 'i'; });
    var pool = uprights.length ? uprights : styles;
    var picked = {};

    [400, 700].forEach(function (target) {
      var best = null;
      pool.forEach(function (style) {
        var distance = Math.abs(parseInt(style, 10) - target);
        if (best === null || distance < best[0]) best = [distance, style];
      });
      if (best) picked[best[1]] = true;
    });

    return picked;
  }

  function buildStyles() {
    var picked = defaults(chosen.styles);

    ['upright', 'italic'].forEach(function (group) {
      var box = modal.querySelector('[data-enrove-font-list="' + group + '"]');
      var fieldset = modal.querySelector('[data-enrove-font-group="' + group + '"]');
      var styles = chosen.styles.filter(function (style) {
        return (style.slice(-1) === 'i') === (group === 'italic');
      });

      box.textContent = '';
      fieldset.hidden = styles.length === 0;

      styles.forEach(function (style) {
        var weight = style.replace('i', '');
        var label = document.createElement('label');
        label.className = 'g-font-add__style';

        var input = document.createElement('input');
        input.type = 'checkbox';
        input.value = style;
        input.checked = !!picked[style];

        var name = document.createElement('span');
        name.className = 'g-font-add__style-name';
        name.textContent = t.weights[weight] || weight;

        var number = document.createElement('span');
        number.className = 'g-font-add__style-weight';
        number.textContent = weight;

        label.appendChild(input);
        label.appendChild(name);
        label.appendChild(number);
        box.appendChild(label);
      });
    });
  }

  function enterScreen(screen, className) {
    screen.classList.remove('is-entering-forward', 'is-entering-back');
    void screen.offsetWidth;
    screen.classList.add(className);
  }

  function showStyles() {
    buildStyles();
    meta.textContent = describe(chosen);
    title.textContent = format(t.titleStyles, chosen.name);
    setStatus('');
    findScreen.hidden = true;
    stylesScreen.hidden = false;
    enterScreen(stylesScreen, 'is-entering-forward');
    var first = stylesScreen.querySelector('input:checked') || stylesScreen.querySelector('input');
    if (first) first.focus();
  }

  function showFind(direction) {
    title.textContent = t.titleFind;
    stylesScreen.hidden = true;
    findScreen.hidden = false;
    if (direction) enterScreen(findScreen, direction);
    search.focus();
  }

  function setStatus(message, isError) {
    status.textContent = message;
    status.classList.toggle('is-error', !!isError);
  }

  function setBusy(state) {
    busy = state;
    submit.disabled = state;
    back.disabled = state;
    submit.textContent = state ? t.adding : (cfg.systemFonts ? t.switchAndAdd : t.add);
    modal.classList.toggle('is-busy', state);
  }

  back.addEventListener('click', function () {
    if (!busy) showFind('is-entering-back');
  });

  // ── Adding ─────────────────────────────────────────────────────────────

  function post(styles) {
    var body = new FormData();
    body.append('action', 'enrove_font_add_google');
    body.append('nonce', cfg.nonce);
    body.append('family', chosen.name);
    body.append('switch_source', cfg.systemFonts ? '1' : '0');
    body.append('context', cfg.context);
    styles.forEach(function (style) {
      body.append('styles[]', style);
    });

    return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (response) {
        return response.json().catch(function () {
          return { success: false, data: { message: t.network } };
        });
      }, function () {
        return { success: false, data: { message: t.network } };
      })
      .then(function (json) {
        // admin-ajax answers a stale nonce with a bare -1.
        if (json === -1) return { success: false, data: { message: t.expired } };
        return json;
      });
  }

  submit.addEventListener('click', function () {
    if (busy || !chosen) return;

    var styles = Array.prototype.map.call(stylesScreen.querySelectorAll('input[type="checkbox"]:checked'), function (input) {
      return input.value;
    });
    if (!styles.length) {
      setStatus(t.noStyle, true);
      return;
    }

    setStatus('');
    setBusy(true);

    post(styles).then(function (json) {
      if (!json || !json.success) {
        setBusy(false);
        setStatus((json && json.data && json.data.message) || t.network, true);
        return;
      }

      var font = json.data;

      // Settings lists added fonts, so it reloads; the message was queued for
      // the page that comes back.
      if (cfg.context === 'settings') {
        window.location.reload();
        return;
      }

      taken[normalize(font.label)] = true;
      cfg.systemFonts = false;
      setBusy(false);
      dialog.close();
      if (typeof window.enroveShowToast === 'function') window.enroveShowToast(font.message, 'success');
      if (opener) opener.dispatchEvent(new CustomEvent('enrove:font-added', { bubbles: true, detail: font }));
    });
  });

  // ── Opening ────────────────────────────────────────────────────────────

  document.addEventListener('click', function (e) {
    var target = e.target instanceof Element ? e.target : null;
    if (!target) return;

    var open = target.closest('[data-enrove-font-open]');
    if (open) {
      e.preventDefault();
      opener = open;
      chosen = null;
      setBusy(false);
      setStatus('');
      findScreen.hidden = false;
      stylesScreen.hidden = true;
      title.textContent = t.titleFind;
      dialog.open();
      // After open(), which focuses the frame.
      window.requestAnimationFrame(function () { search.focus(); });
      load().then(render);
      return;
    }

    if (modal.contains(target) && target.closest('[data-enrove-font-close]') && !busy) {
      dialog.close();
    }
  });
})();
