// ── Add a font (Settings → Fonts) ──────────────────────────────────────────
// Drives the server-rendered dialog (Enrove\Pages\Font_Dialog::render()).
// Google Fonts: screen one finds a family in the index the plugin ships,
// searched here in the browser, so typing sends nothing anywhere. Screen two
// chooses its styles; Add sends one request to this site, which checks the
// family again and downloads it. Upload files stands in screen one's place:
// a name, a kind, a file per style (its style guessed from its name, its
// first bytes checked here and again on the server) and the licence box.
// Either way, on Settings the page reloads to list the new font, and the
// server has queued the message for it. Elsewhere the dialog closes, shows
// the message as a toast, and announces the font with an `enrove:font-added`
// event on the button that opened it.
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
  var controls = modal.querySelector('[data-enrove-font-controls]');
  var uploadScreen = modal.querySelector('[data-enrove-font-upload]');
  var uploadName = modal.querySelector('[data-enrove-font-upload-name]');
  var uploadCategory = modal.querySelector('[data-enrove-font-upload-category]');
  var uploadInput = modal.querySelector('[data-enrove-font-files]');
  var drop = modal.querySelector('[data-enrove-font-drop]');
  var fileList = modal.querySelector('[data-enrove-font-file-list]');
  var licence = modal.querySelector('[data-enrove-font-licence]');
  var uploadStatus = modal.querySelector('[data-enrove-font-upload-status]');
  var uploadSubmit = modal.querySelector('[data-enrove-font-upload-submit]');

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
  var mode = 'google';
  var reserved = {};
  // The files chosen for an upload: { file, face: '700i', error: '' }.
  var picked = [];
  var nameEdited = false;

  // A file per style, so never more than there are styles.
  var MAX_FILES = 18;

  // What a font file opens with; Font_Library::UPLOAD_FORMATS on the server.
  var SIGNATURES = ['wOF2', 'wOFF', 'OTTO', '\u0000\u0001\u0000\u0000', 'true'];

  // Words in a file's name and the weight each means, longest first so that
  // "semibold" is not read as "bold".
  var WEIGHT_WORDS = [
    ['extralight', 200], ['ultralight', 200], ['semibold', 600], ['demibold', 600],
    ['extrabold', 800], ['ultrabold', 800], ['hairline', 100], ['regular', 400],
    ['medium', 500], ['normal', 400], ['light', 300], ['heavy', 800], ['black', 900],
    ['thin', 100], ['book', 400], ['roman', 400], ['bold', 700],
  ];

  (cfg.taken || []).forEach(function (name) {
    taken[name] = true;
  });
  (cfg.reserved || []).forEach(function (name) {
    reserved[name] = true;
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
    controls.hidden = true;
    findScreen.hidden = true;
    stylesScreen.hidden = false;
    enterScreen(stylesScreen, 'is-entering-forward');
    var first = stylesScreen.querySelector('input:checked') || stylesScreen.querySelector('input');
    if (first) first.focus();
  }

  function showFind(direction) {
    title.textContent = t.titleFind;
    stylesScreen.hidden = true;
    controls.hidden = false;
    findScreen.hidden = false;
    if (direction) enterScreen(findScreen, direction);
    search.focus();
  }

  // Google Fonts or Upload files: the first screen for each, under the same
  // controls row, the search shown only for Google.
  function setMode(next, focus) {
    mode = next === 'upload' ? 'upload' : 'google';
    Array.prototype.forEach.call(modal.querySelectorAll('[data-enrove-font-source]'), function (radio) {
      radio.checked = radio.value === mode;
    });
    title.textContent = t.titleFind;
    stylesScreen.hidden = true;
    controls.hidden = false;
    search.hidden = mode !== 'google';
    findScreen.hidden = mode !== 'google';
    uploadScreen.hidden = mode !== 'upload';
    if (!focus) return;
    if (mode === 'google') {
      search.focus();
    } else {
      (uploadName.value ? uploadInput : uploadName).focus();
    }
  }

  function setStatus(message, isError, target) {
    var line = target || status;
    line.textContent = message;
    line.classList.toggle('is-error', !!isError);
  }

  function setBusy(state, label) {
    busy = state;
    [submit, uploadSubmit].forEach(function (button) {
      button.disabled = state;
      button.textContent = state && label ? label : (cfg.systemFonts ? t.switchAndAdd : t.add);
    });
    back.disabled = state;
    modal.classList.toggle('is-busy', state);
  }

  back.addEventListener('click', function () {
    if (!busy) showFind('is-entering-back');
  });

  // ── Adding ─────────────────────────────────────────────────────────────

  function send(body) {
    body.append('nonce', cfg.nonce);
    body.append('switch_source', cfg.systemFonts ? '1' : '0');
    body.append('context', cfg.context);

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

  // The same ending for either source. Settings lists added fonts, so it
  // reloads, and the message was queued for the page that comes back.
  function finish(json, line) {
    if (!json || !json.success) {
      setBusy(false);
      setStatus((json && json.data && json.data.message) || t.network, true, line);
      return;
    }

    var font = json.data;
    if (cfg.context === 'settings') {
      window.location.reload();
      return;
    }

    taken[normalize(font.label)] = true;
    reserved[normalize(font.label)] = true;
    cfg.systemFonts = false;
    Array.prototype.forEach.call(modal.querySelectorAll('.g-font-add__switch'), function (notice) {
      notice.hidden = true;
    });
    if (mode === 'upload') resetUpload();
    setBusy(false);
    dialog.close();
    if (typeof window.enroveShowToast === 'function') window.enroveShowToast(font.message, 'success');
    if (opener) opener.dispatchEvent(new CustomEvent('enrove:font-added', { bubbles: true, detail: font }));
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
    setBusy(true, t.adding);

    var body = new FormData();
    body.append('action', 'enrove_font_add_google');
    body.append('family', chosen.name);
    styles.forEach(function (style) {
      body.append('styles[]', style);
    });
    send(body).then(function (json) { finish(json); });
  });

  // ── Upload files ───────────────────────────────────────────────────────

  function size(bytes) {
    return bytes < 1048576 ? Math.max(1, Math.round(bytes / 1024)) + ' KB' : (bytes / 1048576).toFixed(1) + ' MB';
  }

  function styleLabel(face) {
    var weight = face.replace('i', '');
    var name = t.weights[weight] || weight;
    return (face.slice(-1) === 'i' ? format(t.italicStyle, name) : name) + ' · ' + weight;
  }

  // From the file's name: 'Sohne-Halbfett-Kursiv.woff2' is hard to read,
  // but 'AcmeSans-BoldItalic.woff2', 'acme_sans_700i.otf' and
  // 'AcmeSans-SemiBold.ttf' are not. Regular when nothing says otherwise,
  // and a style no other file has taken when that one is.
  function guessFace(fileName, used) {
    var base = fileName.replace(/\.[^.]+$/, '').toLowerCase();
    var flat = base.replace(/[\s._-]+/g, '');
    var italic = /italic|oblique|kursiv/.test(flat) || /(^|[\s._-])(it|i)$/.test(base) || /\d00i$/.test(flat);
    var weight = 400;
    var number = flat.match(/([1-9]00)i?$/) || base.match(/(?:^|[\s._-])([1-9]00)(?:[\s._-]|i?$)/);

    if (number) {
      weight = parseInt(number[1], 10);
    } else {
      for (var i = 0; i < WEIGHT_WORDS.length; i++) {
        if (flat.indexOf(WEIGHT_WORDS[i][0]) !== -1) {
          weight = WEIGHT_WORDS[i][1];
          break;
        }
      }
    }

    var face = String(weight) + (italic ? 'i' : '');
    return used[face] ? '' : face;
  }

  // 'AcmeSans-Bold.woff2' → 'Acme Sans': the part before the first
  // separator, its capitals spaced. Only offered while the name is empty.
  function guessName(fileName) {
    var stem = fileName.replace(/\.[^.]+$/, '').split(/[-_]/)[0];
    return stem.replace(/([a-z])([A-Z])/g, '$1 $2').trim();
  }

  function readSignature(item) {
    if (!item.file.slice || typeof FileReader === 'undefined') return;
    var reader = new FileReader();
    reader.onload = function () {
      var bytes = new Uint8Array(reader.result || new ArrayBuffer(0));
      var head = String.fromCharCode.apply(null, Array.prototype.slice.call(bytes, 0, 4));
      if (SIGNATURES.indexOf(head) === -1) {
        item.error = t.notFont;
        renderFiles();
      }
    };
    reader.readAsArrayBuffer(item.file.slice(0, 4));
  }

  function addFiles(files) {
    var used = {};
    picked.forEach(function (item) { if (item.face) used[item.face] = true; });

    Array.prototype.forEach.call(files || [], function (file) {
      if (picked.length >= MAX_FILES) {
        setStatus(format(t.tooMany, MAX_FILES), true, uploadStatus);
        return;
      }
      var item = { file: file, face: guessFace(file.name, used), error: '' };
      if (item.face) used[item.face] = true;
      if (file.size > cfg.maxFileBytes) item.error = format(t.tooBig, size(cfg.maxFileBytes));
      picked.push(item);
      readSignature(item);
    });

    if (!uploadName.value.trim() && !nameEdited && picked.length) {
      uploadName.value = guessName(picked[0].file.name);
    }

    // So choosing the same file again, after removing it, still fires.
    uploadInput.value = '';
    renderFiles();
  }

  function renderFiles() {
    var counts = {};
    picked.forEach(function (item) { if (item.face) counts[item.face] = (counts[item.face] || 0) + 1; });

    fileList.textContent = '';
    picked.forEach(function (item, index) {
      var row = document.createElement('li');
      row.className = 'g-font-add__file';
      var problem = item.error || (item.face && counts[item.face] > 1 ? t.sameStyle : '');
      if (problem) row.classList.add('is-error');

      var text = document.createElement('span');
      text.className = 'g-font-add__file-text';
      var name = document.createElement('span');
      name.className = 'g-font-add__file-name';
      name.textContent = item.file.name;
      var detail = document.createElement('span');
      detail.className = 'g-font-add__file-detail';
      detail.textContent = problem || size(item.file.size);
      text.appendChild(name);
      text.appendChild(detail);

      var select = document.createElement('select');
      select.className = 'g-font-add__file-style';
      select.setAttribute('aria-label', format(t.styleOf, item.file.name));
      select.setAttribute('data-index', String(index));
      if (!item.face) {
        var none = document.createElement('option');
        none.value = '';
        none.textContent = '—';
        select.appendChild(none);
      }
      [['', t.upright], ['i', t.italic]].forEach(function (group) {
        var optgroup = document.createElement('optgroup');
        optgroup.label = group[1];
        for (var weight = 100; weight <= 900; weight += 100) {
          var option = document.createElement('option');
          option.value = weight + group[0];
          option.textContent = styleLabel(option.value);
          optgroup.appendChild(option);
        }
        select.appendChild(optgroup);
      });
      select.value = item.face;

      var remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'g-font-add__file-remove';
      remove.setAttribute('data-index', String(index));
      remove.setAttribute('aria-label', format(t.removeFile, item.file.name));
      remove.innerHTML = '<svg width="12" height="12" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/></svg>';

      row.appendChild(text);
      row.appendChild(select);
      row.appendChild(remove);
      fileList.appendChild(row);
    });

    fileList.hidden = picked.length === 0;
  }

  function resetUpload() {
    picked = [];
    nameEdited = false;
    uploadName.value = '';
    uploadCategory.value = 'sans-serif';
    licence.checked = false;
    setStatus('', false, uploadStatus);
    renderFiles();
  }

  // The first thing that would stop the server, said here before anything
  // is sent: '' when there is none.
  function uploadProblem() {
    var name = uploadName.value.trim();
    if (!name) return t.needName;
    if (reserved[normalize(name)]) return format(t.nameTaken, name);
    if (!picked.length) return t.needFiles;

    var faces = {};
    var bytes = 0;
    for (var i = 0; i < picked.length; i++) {
      var item = picked[i];
      if (item.error || !item.face || faces[item.face]) return t.fixFiles;
      faces[item.face] = true;
      bytes += item.file.size;
    }

    // Fields and multipart framing take a little of the limit too.
    if (cfg.maxRequestBytes > 0 && bytes + 65536 > cfg.maxRequestBytes) {
      return format(t.tooMuch, size(cfg.maxRequestBytes));
    }
    if (!licence.checked) return t.needLicence;
    return '';
  }

  uploadInput.addEventListener('change', function () {
    setStatus('', false, uploadStatus);
    addFiles(uploadInput.files);
  });

  uploadName.addEventListener('input', function () {
    nameEdited = uploadName.value.trim() !== '';
  });

  fileList.addEventListener('change', function (e) {
    var select = e.target instanceof Element ? e.target.closest('.g-font-add__file-style') : null;
    if (!select) return;
    picked[Number(select.getAttribute('data-index'))].face = select.value;
    renderFiles();
  });

  fileList.addEventListener('click', function (e) {
    var button = e.target instanceof Element ? e.target.closest('.g-font-add__file-remove') : null;
    if (!button || busy) return;
    var index = Number(button.getAttribute('data-index'));
    picked.splice(index, 1);
    renderFiles();
    // Focus stays in the list rather than falling to the top of the dialog.
    var rows = fileList.querySelectorAll('.g-font-add__file-remove');
    if (rows.length) {
      rows[Math.min(index, rows.length - 1)].focus();
    } else {
      uploadInput.focus();
    }
  });

  ['dragenter', 'dragover'].forEach(function (type) {
    drop.addEventListener(type, function (e) {
      e.preventDefault();
      drop.classList.add('is-over');
    });
  });
  ['dragleave', 'drop'].forEach(function (type) {
    drop.addEventListener(type, function (e) {
      e.preventDefault();
      if (type === 'dragleave' && drop.contains(e.relatedTarget)) return;
      drop.classList.remove('is-over');
    });
  });
  drop.addEventListener('drop', function (e) {
    if (busy) return;
    setStatus('', false, uploadStatus);
    addFiles(e.dataTransfer && e.dataTransfer.files);
  });

  uploadSubmit.addEventListener('click', function () {
    if (busy) return;

    var problem = uploadProblem();
    if (problem) {
      setStatus(problem, true, uploadStatus);
      return;
    }

    setStatus('', false, uploadStatus);
    setBusy(true, t.uploading);

    var body = new FormData();
    body.append('action', 'enrove_font_add_upload');
    body.append('family', uploadName.value.trim());
    body.append('category', uploadCategory.value);
    body.append('licence', '1');
    picked.forEach(function (item) {
      body.append('files[]', item.file, item.file.name);
      body.append('faces[]', item.face);
    });
    send(body).then(function (json) { finish(json, uploadStatus); });
  });

  modal.addEventListener('change', function (e) {
    var radio = e.target instanceof Element ? e.target.closest('[data-enrove-font-source]') : null;
    if (radio && !busy) setMode(radio.value, false);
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
      setStatus('', false, uploadStatus);
      // Back where it was left: a half-made upload keeps its files.
      setMode(mode, false);
      dialog.open();
      // After open(), which focuses the frame.
      window.requestAnimationFrame(function () { setMode(mode, true); });
      load().then(render);
      return;
    }

    if (modal.contains(target) && target.closest('[data-enrove-font-close]') && !busy) {
      dialog.close();
    }
  });

  renderFiles();
})();

// ── Remove an added font (Settings → Fonts) ───────────────────────────────
// One server-rendered confirmation per added family, each its own form, so
// this only opens and closes them; removing is a plain form post.
(function () {
  if (typeof window.enroveDialog !== 'function') return;

  var dialogs = {};

  function dialogFor(id) {
    if (!dialogs[id]) {
      var modal = document.getElementById(id);
      if (!modal || !modal.hasAttribute('data-enrove-font-remove')) return null;
      dialogs[id] = { modal: modal, dialog: window.enroveDialog(modal) };
    }
    return dialogs[id];
  }

  document.addEventListener('click', function (e) {
    var target = e.target instanceof Element ? e.target : null;
    if (!target) return;

    var open = target.closest('[data-enrove-font-remove-open]');
    if (open) {
      var found = dialogFor(open.getAttribute('data-enrove-font-remove-open'));
      if (found) found.dialog.open();
      return;
    }

    var close = target.closest('[data-enrove-font-remove-close]');
    var modal = close ? close.closest('[data-enrove-font-remove]') : null;
    if (modal && dialogs[modal.id]) dialogs[modal.id].dialog.close();
  });

  // One press, one removal.
  document.addEventListener('submit', function (e) {
    var form = e.target instanceof HTMLFormElement ? e.target : null;
    if (!form || !form.closest('[data-enrove-font-remove]')) return;
    var button = form.querySelector('[type="submit"]');
    if (button && button.disabled) {
      e.preventDefault();
      return;
    }
    if (button) button.disabled = true;
  });
})();

// ── The folio editor's font pickers ────────────────────────────────────────
// A font added from the editor joins both pickers at once, under Added fonts,
// without a reload that would lose unsaved changes. Neither picker's choice
// changes: one link serves both, and the toast says where the font is.
(function () {
  var cfg = window.ENROVE_FONTS;
  var selects = ['g-header-font', 'g-body-font'].map(function (id) {
    return document.getElementById(id);
  }).filter(Boolean);
  if (!cfg || !selects.length) return;

  document.addEventListener('enrove:font-added', function (e) {
    var font = e.detail;
    if (!font || !font.key) return;

    selects.forEach(function (select) {
      var exists = Array.prototype.some.call(select.options, function (option) {
        return option.value === font.key;
      });
      if (exists) return;

      var group = select.querySelector('optgroup[data-enrove-added-fonts]');
      if (!group) {
        group = document.createElement('optgroup');
        group.label = cfg.i18n.addedGroup;
        group.setAttribute('data-enrove-added-fonts', '');
        select.appendChild(group);
      }

      var option = document.createElement('option');
      option.value = font.key;
      option.textContent = font.label;
      group.appendChild(option);
    });
  });
})();
