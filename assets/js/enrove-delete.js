// ── Deleting folios for good (All Folios) ─────────────────────────────────
// A folio's pages are deleted with it, so a row's Delete Permanently and the
// bulk action ask first, naming each folio and how many pages it has. The
// dialog and what it says come from All_Folios::display_delete_dialog(),
// which prints it only where folios can be deleted for good. Without this
// script both work as core's do, with no question.
(function () {
  var modal = document.getElementById('g-delete-modal');
  if (!modal || typeof window.enroveDialog !== 'function') return;

  var folios = JSON.parse(modal.getAttribute('data-folios') || '{}');
  var title = modal.querySelector('#g-delete-title');
  var warning = modal.querySelector('[data-enrove-delete-warning]');
  var list = modal.querySelector('[data-enrove-delete-list]');
  var go = modal.querySelector('[data-enrove-delete-go]');
  var dialog = window.enroveDialog(modal);
  var proceed = null;

  function ask(ids, onConfirm) {
    var form = ids.length === 1 ? 'data-one' : 'data-many';
    title.textContent = title.getAttribute(form);
    warning.textContent = warning.getAttribute(form);

    list.textContent = '';
    ids.forEach(function (id) {
      var item = document.createElement('li');
      var name = document.createElement('strong');
      var pages = document.createElement('span');
      name.textContent = folios[id].title;
      pages.textContent = folios[id].pages;
      item.append(name, pages);
      list.append(item);
    });

    proceed = onConfirm;
    dialog.open();
  }

  document.addEventListener('click', function (e) {
    var target = e.target instanceof Element ? e.target : null;
    if (!target) return;

    if (modal.contains(target)) {
      if (target.closest('[data-enrove-delete-close]')) dialog.close();
      return;
    }

    var link = target.closest('#the-list a.submitdelete');
    if (!link) return;
    // Trash is the same link with another action, and can be undone.
    var params = new URL(link.href).searchParams;
    var id = params.get('post');
    if (params.get('action') !== 'delete' || !folios[id]) return;

    e.preventDefault();
    ask([id], function () {
      window.location.href = link.href;
    });
  });

  var form = document.getElementById('posts-filter');
  if (form) {
    form.addEventListener('submit', function (e) {
      // The order process_bulk_action() reads them in.
      var chosen = [form.elements.action, form.elements.action2].filter(function (select) {
        return select && select.value !== '-1';
      })[0];
      if (!chosen || chosen.value !== 'delete') return;

      var ids = Array.prototype.map.call(form.querySelectorAll('input[name="post[]"]:checked'), function (box) {
        return box.value;
      }).filter(function (id) {
        return folios[id];
      });
      if (!ids.length) return;

      e.preventDefault();
      ask(ids, function () {
        form.submit();
      });
    });
  }

  go.addEventListener('click', function () {
    if (!proceed || go.disabled) return;
    // One press, one delete.
    go.disabled = true;
    go.textContent = go.getAttribute('data-label-busy');
    proceed();
  });

  // Back to this page from the browser's cache: the question is over.
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    go.disabled = false;
    go.textContent = go.getAttribute('data-label');
    dialog.close();
  });
})();
