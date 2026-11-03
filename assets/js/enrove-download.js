// ── Stepped downloads ──────────────────────────────────────────────────────
// The theme fonts and the sample photos download as a series of short
// requests to First_Run's step endpoint, so progress can be shown and a slow
// host never times out. The first-run dialog runs them through
// window.enroveDownload; so do Download Fonts and Download Photos on
// Settings, whose forms still post to their own handlers without script.
(function () {
  var cfg = window.ENROVE_DOWNLOAD;
  if (!cfg) return;

  var t = cfg.i18n || {};

  function format(template) {
    var args = Array.prototype.slice.call(arguments, 1);
    return String(template).replace(/%(\d+)\$s|%s/g, function (match, index) {
      var value = index ? args[index - 1] : args.shift();
      return value === undefined ? '' : String(value);
    });
  }

  function post(action, item) {
    var body = new FormData();
    body.append('action', action);
    body.append('nonce', cfg.nonce);
    body.append('item', item);

    return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (response) {
        return response.json().catch(function () {
          return { success: false, data: { message: t.network } };
        });
      })
      .then(function (json) {
        // admin-ajax answers a stale nonce with a bare -1.
        return json === -1 ? { success: false, data: { message: t.expired } } : json;
      })
      .then(function (json) {
        if (!json || !json.success) {
          throw new Error((json && json.data && json.data.message) || t.network);
        }
        return json.data;
      }, function (error) {
        if (error && error.message && error.message !== 'Failed to fetch') throw error;
        throw new Error(t.network);
      });
  }

  // A failure the server reported, as against a request that was cut off:
  // leaving the page aborts one, and the server may well finish that step.
  function serverError(message) {
    var error = new Error(message);
    error.serverFailed = true;
    return error;
  }

  // One step at a time until the item is on disk, the server reports a
  // failure, or a step makes no progress. onStep gets each step's answer.
  function run(item, present, onStep) {
    function step(before) {
      return post('enrove_first_run_step', item).then(function (data) {
        if (onStep) onStep(data);
        if (data.state === 'ready') return data;
        if (data.failed > 0) throw serverError(data.error);
        // Only ask again when the last step got somewhere: a file that
        // "downloads" but never counts as present would otherwise loop.
        if (data.remaining > 0 && data.present > before) return step(data.present);
        throw serverError(t.stalled);
      });
    }
    return step(present);
  }

  window.enroveDownload = { post: post, run: run, format: format };

  // ── Settings: Download Fonts and Download Photos ────────────────────────
  // The press runs the steps in place: the button says it is busy, a bar
  // under the item counts the files, and the finished tab reloads with the
  // outcome. A failure stays on the page, under the button that can retry.

  var running = false;

  function setBusy(form, busy) {
    Array.prototype.forEach.call(form.querySelectorAll('button'), function (button) {
      // aria-disabled rather than disabled, so the pressed button keeps focus.
      button.classList.toggle('disabled', busy);
      if (busy) {
        button.setAttribute('aria-disabled', 'true');
      } else {
        button.removeAttribute('aria-disabled');
      }
    });
    var main = form.querySelector('[data-enrove-download-label]');
    if (main) {
      main.textContent = busy ? t.downloading : main.getAttribute('data-enrove-download-label');
    }
  }

  function start(form, progress) {
    var item = form.getAttribute('data-enrove-download');
    var bar = progress.querySelector('progress');
    var text = progress.querySelector('[data-enrove-download-text]');
    var live = progress.querySelector('[data-enrove-download-live]');
    var total = parseInt(progress.getAttribute('data-total'), 10) || 0;
    var present = parseInt(progress.getAttribute('data-present'), 10) || 0;
    var counted = item === 'photos' ? t.photos : t.fonts;

    running = true;
    setBusy(form, true);
    progress.hidden = false;
    progress.classList.remove('is-error');
    // Where the files stand, or indeterminate until the first step says how
    // far it got.
    bar.max = total || 1;
    if (present > 0) {
      bar.value = present;
    } else {
      bar.removeAttribute('value');
    }
    text.textContent = present > 0 ? format(counted, present, total) : t.preparing;
    live.textContent = item === 'photos' ? t.startedPhotos : t.startedFonts;

    run(item, present, function (data) {
      bar.max = data.total || 1;
      bar.value = data.present;
      text.textContent = format(counted, data.present, data.total);
      progress.setAttribute('data-present', String(data.present));
    }).then(function () {
      running = false;
      text.textContent = t.finishing;
      window.location.assign(progress.getAttribute('data-done-url'));
    }, function (error) {
      running = false;
      setBusy(form, false);
      progress.classList.add('is-error');
      bar.value = parseInt(progress.getAttribute('data-present'), 10) || 0;
      text.textContent = format(t.failed, error.message);
      live.textContent = text.textContent;
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll('form[data-enrove-download]'), function (form) {
    var progress = document.querySelector('[data-enrove-download-progress="' + form.getAttribute('data-enrove-download') + '"]');
    if (!progress || typeof window.fetch !== 'function') return;

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!running) start(form, progress);
    });
    // A busy split button's menu stays shut.
    form.addEventListener('click', function (event) {
      if (running && event.target instanceof Element && event.target.closest('[data-enrove-menu-toggle]')) {
        event.preventDefault();
        event.stopImmediatePropagation();
      }
    }, true);
  });

  // Leaving mid-download stops it between files; nothing half-written is
  // kept, but the rest waits for another press. Worth one question.
  window.addEventListener('beforeunload', function (event) {
    if (!running) return;
    event.preventDefault();
    event.returnValue = t.leaveWarning;
    return t.leaveWarning;
  });
})();
