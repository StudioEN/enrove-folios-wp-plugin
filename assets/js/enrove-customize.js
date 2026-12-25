/**
 * The folio editor's Customize tab (Pages\Folio_Customize), and the picture of
 * the folio on Setup's Theme card.
 *
 * Both show the folio itself in a frame drawn at a real window's width and
 * scaled to fit. On Customize, every choice asks for the frame again with the
 * form's fields in its address (Themes\Customize_Preview); nothing is saved
 * until Save, which enrove-main.js runs. A new frame loads behind the one on
 * show and takes its place when it is ready, so the preview does not blink.
 */
(function () {
  'use strict'

  // On a new folio's Setup, once for each person: where its design is changed
  // (Folio_Customize::get_tip_attributes()).
  var tipTab = document.querySelector('[data-enrove-tip]')
  if (tipTab && window.enroveShowToggletip) {
    window.enroveShowToggletip(tipTab, {
      message: tipTab.getAttribute('data-enrove-tip'),
      type: 'info',
      action: {
        label: tipTab.getAttribute('data-enrove-tip-button'),
        onPress: function () {
          // Kept alive, as the next press may leave the page.
          fetch(window.ajaxurl, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            body: new URLSearchParams({
              action: 'enrove_customize_tip',
              nonce: tipTab.getAttribute('data-enrove-tip-nonce')
            })
          }).catch(function () {})
          tipTab.focus()
        }
      }
    })
  }

  var DESKTOP = 1280
  var PHONE = 390
  var HEX = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i

  /** A folio in a box: `width` is the window it is drawn for. */
  function createStage(box) {
    var frame = box.querySelector('iframe')
    var pending = null
    var width = DESKTOP
    var timer = null

    function fit() {
      [frame, pending].forEach(function (one) {
        if (!one) return
        var scale = Math.min(1, box.clientWidth / width)
        // A box wider than a desktop window shows the folio at its own width.
        var drawn = width === DESKTOP ? Math.max(width, box.clientWidth) : width
        one.style.width = drawn + 'px'
        one.style.height = Math.ceil(box.clientHeight / scale) + 'px'
        one.style.transform = 'scale(' + scale + ')'
        one.style.left = Math.max(0, (box.clientWidth - drawn * scale) / 2) + 'px'
      })
    }

    function getScroll() {
      try {
        return frame.contentWindow.scrollY
      } catch (error) {
        return 0
      }
    }

    function show(next) {
      if (next !== pending) return
      clearTimeout(timer)
      var top = getScroll()
      try {
        next.contentWindow.scrollTo({ top: top, behavior: 'instant' })
      } catch (error) {
        // A frame that answered with an error page of another origin.
      }
      next.classList.remove('is-loading')
      frame.remove()
      frame = next
      pending = null
      box.removeAttribute('aria-busy')
    }

    new ResizeObserver(fit).observe(box)
    fit()

    return {
      setWidth: function (value) {
        width = value
        fit()
      },
      /** Where the reader has gone in the preview: the page's ID, or ''. */
      getPage: function () {
        try {
          return new URL(frame.contentWindow.location.href).searchParams.get('p') || ''
        } catch (error) {
          return ''
        }
      },
      load: function (url) {
        if (pending) pending.remove()
        clearTimeout(timer)
        var next = frame.cloneNode(false)
        next.removeAttribute('loading')
        next.classList.add('is-loading')
        next.src = url
        pending = next
        box.setAttribute('aria-busy', 'true')
        next.addEventListener('load', function () { show(next) })
        // One slow file should not hold back a page that can be seen.
        timer = setTimeout(function () { show(next) }, 8000)
        box.appendChild(next)
        fit()
      }
    }
  }

  // ── Setup: the Theme card ────────────────────────────────────────────────
  var picture = document.querySelector('[data-enrove-folio-picture]')
  if (picture) {
    var card = createStage(picture)
    var address = picture.querySelector('iframe').src
    document.addEventListener('enrove:folio-saved', function () {
      card.load(address)
    })
  }

  // ── Customize ────────────────────────────────────────────────────────────
  var root = document.querySelector('[data-enrove-customize]')
  if (!root) return

  var form = root.closest('form')
  var panel = root.querySelector('.g-customize__panel')
  var stage = createStage(root.querySelector('[data-customize-stage]'))
  var status = root.querySelector('[data-customize-status]')
  var discard = root.querySelector('[data-customize-discard]')
  var colors = panel.querySelector('.g-colors')
  var fieldNames = root.getAttribute('data-preview-fields').split(',')
  var shownUrl = ''
  var previewTimer = null
  var hasChanges = false

  function getControls() {
    return Array.prototype.filter.call(form.elements, function (control) {
      return panel.contains(control)
    })
  }

  function getUrl(page) {
    var url = new URL(root.getAttribute('data-preview-url'), window.location.href)
    if (page) {
      url.searchParams.delete('folio_id')
      url.searchParams.set('p', page)
      url.searchParams.set('post_type', 'enrove_folio_page')
    }
    // set() and not append(): of a hidden 0 and a ticked 1, the later one counts.
    new FormData(form).forEach(function (value, name) {
      if (fieldNames.indexOf(name) !== -1) url.searchParams.set(name, value)
    })
    return url.href
  }

  function schedulePreview(page) {
    clearTimeout(previewTimer)
    previewTimer = setTimeout(function () {
      var url = getUrl(page || stage.getPage())
      if (url !== shownUrl) {
        shownUrl = url
        stage.load(url)
      }
    }, 250)
  }

  // ── Colors: the text field holds the value, and the swatch picks one ──────
  function readColors(element) {
    return JSON.parse(element.getAttribute('data-colors'))
  }

  function toLongHex(value) {
    return value.length === 4 ? value.replace(/[0-9a-f]/gi, '$&$&') : value
  }

  /** Empty fields show what they leave in place: the set's colors, or the style's. */
  function syncColors() {
    if (!colors) return
    var look = panel.querySelector('[name="wp_variation"]:checked')
    var set = panel.querySelector('[name="wp_color_set"]:checked')
    var ofStyle = readColors(look || colors)
    var base = set && set.value ? readColors(set) : ofStyle

    colors.querySelectorAll('[data-color-field]').forEach(function (row) {
      var field = row.querySelector('[data-color-value]')
      var swatch = row.querySelector('[data-color-swatch]')
      var value = field.value.trim()
      var shown = value === '' ? base[field.name] : value
      field.placeholder = base[field.name] || colors.getAttribute('data-empty-label')
      swatch.classList.toggle('is-empty', !HEX.test(shown))
      if (HEX.test(shown)) swatch.value = toLongHex(shown)
    })

    var own = panel.querySelector('[name="wp_color_set"][value=""] + span')
    if (own && ofStyle.wp_background) {
      own.style.setProperty('--g-set-one', ofStyle.wp_background)
      own.style.setProperty('--g-set-other', ofStyle.wp_accent && ofStyle.wp_accent !== ofStyle.wp_background ? ofStyle.wp_accent : ofStyle.wp_text)
    }
  }

  panel.addEventListener('input', function (event) {
    if (event.target.matches('[data-color-swatch]')) {
      var field = event.target.closest('[data-color-field]').querySelector('[data-color-value]')
      field.value = event.target.value
      field.removeAttribute('aria-invalid')
      field.dispatchEvent(new Event('input', { bubbles: true }))
    } else if (event.target.matches('[data-color-value]')) {
      event.target.removeAttribute('aria-invalid')
      syncColors()
    }
  })

  panel.addEventListener('change', function (event) {
    if (!event.target.matches('[data-color-value]')) return
    var value = event.target.value.trim()
    if (HEX.test('#' + value)) value = '#' + value
    if (value !== event.target.value) {
      event.target.value = value
      event.target.dispatchEvent(new Event('input', { bubbles: true }))
    }
    if (value !== '' && !HEX.test(value)) event.target.setAttribute('aria-invalid', 'true')
  })

  // ── A style or a set replaces what the folio had of its own ───────────────
  function clearFields(names) {
    names.forEach(function (name) {
      form.querySelectorAll('[name="' + name + '"]').forEach(function (control) {
        if (control.type === 'radio') {
          control.checked = control.value === ''
        } else {
          control.value = ''
          control.removeAttribute('aria-invalid')
        }
      })
    })
  }

  var OWN_COLORS = ['wp_background', 'wp_text', 'wp_accent']
  var OWN_FONTS = ['header_font', 'body_font']

  // click and not change: pressing the one already chosen goes back to it.
  panel.addEventListener('click', function (event) {
    if (event.target.name === 'wp_variation') {
      clearFields(OWN_COLORS.concat(OWN_FONTS, ['wp_color_set', 'wp_font_set']))
    } else if (event.target.name === 'wp_color_set') {
      clearFields(OWN_COLORS)
    } else {
      return
    }
    syncColors()
    event.target.dispatchEvent(new Event('change', { bubbles: true }))
  })
  panel.addEventListener('change', function (event) {
    if (event.target.name === 'wp_font_set') clearFields(OWN_FONTS)
  })

  // ── The preview follows ───────────────────────────────────────────────────
  function followField(event) {
    if (fieldNames.indexOf(event.target.name) === -1) return
    var page = event.target.getAttribute('data-customize-page')
    schedulePreview(Number(page) > 0 && !stage.getPage() ? page : '')
  }
  panel.addEventListener('input', followField)
  panel.addEventListener('change', followField)

  root.querySelectorAll('[name="customize_width"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      stage.setWidth(this.value === 'phone' ? PHONE : DESKTOP)
    })
  })
  if (window.matchMedia('(max-width: 600px)').matches) {
    root.querySelector('[name="customize_width"][value="phone"]').click()
  }

  panel.addEventListener('click', function (event) {
    var button = event.target.closest('[data-customize-show-all]')
    if (!button) return
    var hidden = document.getElementById(button.getAttribute('aria-controls')).querySelectorAll('label[hidden]')
    hidden.forEach(function (label) { label.hidden = false })
    button.remove()
    hidden[0].querySelector('input').focus()
  })

  // ── Saved, or not yet ─────────────────────────────────────────────────────
  document.addEventListener('enrove:folio-state', function (event) {
    hasChanges = !event.detail.isSaved
    var text = status.getAttribute(hasChanges ? 'data-unsaved' : 'data-saved')
    if (status.textContent !== text) status.textContent = text
    discard.hidden = !hasChanges
  })

  // What was just stored is what Discard changes goes back to.
  document.addEventListener('enrove:folio-saved', function () {
    getControls().forEach(function (control) {
      if (control.options) {
        Array.prototype.forEach.call(control.options, function (option) { option.defaultSelected = option.selected })
      } else if (control.type === 'radio' || control.type === 'checkbox') {
        control.defaultChecked = control.checked
      } else {
        control.defaultValue = control.value
      }
    })
  })

  discard.addEventListener('click', function () {
    getControls().forEach(function (control) {
      if (control.options) {
        Array.prototype.forEach.call(control.options, function (option) { option.selected = option.defaultSelected })
      } else if (control.type === 'radio' || control.type === 'checkbox') {
        control.checked = control.defaultChecked
      } else {
        control.value = control.defaultValue
        control.removeAttribute('aria-invalid')
      }
    })
    syncColors()
    var first = panel.querySelector('input:checked, select, input:not([type="hidden"])')
    first.dispatchEvent(new Event('change', { bubbles: true }))
    schedulePreview()
    // The button is about to go.
    first.focus({ preventScroll: true })
  })

  // ── The fonts and photos this site does not have yet ─────────────────────
  // First_Run::display_offer(). The steps are enrove-download.js's.
  var offer = panel.querySelector('[data-enrove-offer]')
  var isDownloading = false

  function finishOffer() {
    if (!offer) return
    offer.remove()
    offer = null
    // The same address, but the folio behind it has its fonts and photos now.
    shownUrl = ''
    schedulePreview()
  }

  if (offer && window.enroveDownload) {
    var actions = offer.querySelector('[data-enrove-offer-actions]')
    var progress = offer.querySelector('[data-enrove-offer-progress]')
    var bar = progress.querySelector('progress')
    var message = offer.querySelector('[data-enrove-offer-status]')
    var items = offer.getAttribute('data-items').split(',')
    var present = offer.getAttribute('data-present').split(',').map(Number)

    var showProgress = function () {
      var done = present.reduce(function (sum, count) { return sum + count }, 0)
      if (done > 0) bar.value = done
      else bar.removeAttribute('value')
    }

    offer.querySelector('[data-enrove-offer-run]').addEventListener('click', function () {
      if (isDownloading) return
      isDownloading = true
      actions.hidden = true
      message.hidden = true
      progress.hidden = false
      showProgress()

      // In turn, as the dialog does it: two at once are half as likely to
      // finish inside the server's time limit.
      items.reduce(function (chain, item, index) {
        return chain.then(function () {
          return window.enroveDownload.run(item, present[index], function (data) {
            present[index] = data.present
            showProgress()
          })
        })
      }, Promise.resolve()).then(function () {
        isDownloading = false
        window.enroveShowToast(offer.getAttribute('data-done'), 'success')
        finishOffer()
      }, function (error) {
        isDownloading = false
        progress.hidden = true
        actions.hidden = false
        message.textContent = error.message
        message.hidden = false
      })
    })
  }

  document.addEventListener('enrove:setup-finished', finishOffer)

  window.addEventListener('beforeunload', function (event) {
    if (hasChanges || isDownloading) event.preventDefault()
  })
})()
