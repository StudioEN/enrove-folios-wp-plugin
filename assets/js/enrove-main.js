jQuery(function () {
  const settings = window.ENROVE_SETTINGS || {}

  // A form that asks before it submits; the question is its data-enrove-confirm.
  jQuery(document).on('submit', 'form[data-enrove-confirm]', function (e) {
    if (!window.confirm(String(jQuery(this).attr('data-enrove-confirm') || ''))) {
      e.preventDefault()
    }
  })

  // The folio's revision log: Show all / Show less for the older rows.
  jQuery(document).on('click', '[data-enrove-revisions-toggle]', function () {
    const toggle = jQuery(this)
    const expanded = toggle.attr('aria-expanded') === 'true'
    jQuery('.g-revision-row-hidden').toggleClass('hidden', expanded)
    toggle
      .attr('aria-expanded', expanded ? 'false' : 'true')
      .text(String(toggle.attr(expanded ? 'data-show-all' : 'data-show-less') || ''))
  })

  function setThemeSectionVisibility(section, isVisible) {
    const $section = jQuery(section)
    const shouldDisableHiddenFields = String($section.data('disable-hidden-fields') || '') === '1'

    if (isVisible) {
      $section.removeClass('hidden')
      if (shouldDisableHiddenFields) {
        $section.find('input, select, textarea, button').prop('disabled', false)
      }
      return
    }

    $section.addClass('hidden')
    if (shouldDisableHiddenFields) {
      $section.find('input, select, textarea, button').prop('disabled', true)
    }
  }

  // A .g-add-new-modal shell fades out, then takes [hidden] back. Until it
  // does, it still covers the page invisibly, so with reduced motion — no
  // transition, so no transitionend — it has to be hidden straight away.
  function hideAfterFade(modalEl) {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      modalEl.setAttribute('hidden', '')
      return
    }

    // transitionend bubbles, so a button's own hover fade inside the dialog
    // would end this early. Only the dialog's fade counts.
    const dialogEl = modalEl.querySelector('.g-add-new-modal__dialog')
    // Closed before it had begun to show: there is no fade to wait for.
    if (window.getComputedStyle(dialogEl).opacity === '0') {
      modalEl.setAttribute('hidden', '')
      return
    }

    modalEl.addEventListener('transitionend', function handler(event) {
      if (event.target !== dialogEl || event.propertyName !== 'opacity') {
        return
      }
      modalEl.removeEventListener('transitionend', handler)
      if (!modalEl.classList.contains('is-open')) {
        modalEl.setAttribute('hidden', '')
      }
    })
  }

  // Theme cards (Add_New::display_theme_card()) are one radiogroup per
  // .g-folio__themes, used by the Add New picker and the folio editor's Change
  // theme dialog. Moving the selection is shared; what it means is not, so
  // each page passes its own onSelect.
  const themeCardSelector = '.g-folio__themes .g-folio__theme-option'

  // No card selected: Tab reaches the first.
  function clearThemeCards(group) {
    const cards = jQuery(group).find('.g-folio__theme-option')

    // hover:border-gray-300 rides along with the resting border colour. It
    // used to be set in the markup only, so the card the page opened on lost
    // its hover state for good once the selection moved off it.
    cards
      .removeClass('border-indigo-600 ring-1 ring-indigo-600')
      .addClass('border-gray-200 hover:border-gray-300')
      .attr('aria-checked', 'false')
      .attr('tabindex', '-1')
    cards.find('.active-badge').addClass('hidden')
    cards.first().attr('tabindex', '0')
  }

  function markThemeCardSelected(card, moveFocus) {
    const selected = jQuery(card)
    const group = selected.closest('.g-folio__themes')
    clearThemeCards(group)
    group.find('.g-folio__theme-option').attr('tabindex', '-1')

    selected
      .removeClass('border-gray-200 hover:border-gray-300')
      .addClass('border-indigo-600 ring-1 ring-indigo-600')
      .attr('aria-checked', 'true')
      .attr('tabindex', '0')
    selected.find('.active-badge').removeClass('hidden')

    if (moveFocus) {
      selected.trigger('focus')
    }
  }

  // Card values of WordPress themes start with this (Catalog::CHOICE_PREFIX).
  function isWordPressTheme(themeId) {
    return String(themeId || '').indexOf('wordpress-theme:') === 0
  }

  function bindThemeCards(onSelect) {
    function select(card) {
      markThemeCardSelected(card, true)
      onSelect(jQuery(card))
    }

    jQuery(document).on('click', themeCardSelector, function () {
      select(this)
    })

    // Arrow keys move the selection, as in any radiogroup.
    jQuery(document).on('keydown', themeCardSelector, function (event) {
      const keys = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown']
      if (keys.indexOf(event.key) === -1) {
        return
      }

      event.preventDefault()

      const cards = jQuery(this).closest('.g-folio__themes').find('.g-folio__theme-option')
      const currentIndex = cards.index(this)
      if (currentIndex === -1) {
        return
      }

      const isBack = event.key === 'ArrowLeft' || event.key === 'ArrowUp'
      const nextIndex = (currentIndex + (isBack ? -1 : 1) + cards.length) % cards.length
      const nextCard = cards.get(nextIndex)

      if (nextCard) {
        select(nextCard)
      }
    })
  }

  // Folio themes | WordPress themes (Add_New::display_theme_kinds()): shows the
  // panels of the chosen kind, then tells whoever holds the cards.
  function showThemeKind(root, kind) {
    jQuery(root).find('[data-theme-kind]').each(function () {
      this.checked = this.value === kind
    })
    jQuery(root).find('[data-theme-kind-panel]').each(function () {
      const isOff = this.getAttribute('data-theme-kind-panel') !== kind
      if (this.parentElement.classList.contains('g-theme-panels')) {
        this.toggleAttribute('inert', isOff)
      } else {
        this.hidden = isOff
      }
    })
  }

  jQuery(document).on('change', '[data-theme-kind]', function () {
    const root = jQuery(this).closest('[data-theme-kinds]').addClass('is-kind-switched')
    showThemeKind(root, this.value)
    root.trigger('enrove:theme-kind', [this.value])
  })

  // The card chosen among those of the kind on show, if there is one.
  function visibleSelectedCard(root) {
    return jQuery(root).find('[data-theme-kind-panel]').not('[hidden], [inert]').find('.g-folio__theme-option[aria-checked="true"]').first()
  }

  // Hover/focus tooltip for icon-only controls. Lives at the top of the file,
  // not inside a page branch: the folio editor's font resets and copy-link were
  // the first callers, the Add New sample-content hint is the next, and any
  // screen that needs one should be able to reach it.
  function createAdaptiveTooltip(buttonInput, defaultText) {
    const tooltipBtn = buttonInput && buttonInput.jquery ? buttonInput : jQuery(buttonInput)
    if (!tooltipBtn.length) {
      return null
    }

    let tooltipResetTimer = null
    let tooltipBubble = tooltipBtn.find('.g-tooltip-bubble')
    let tooltipArrow = tooltipBtn.find('.g-tooltip-arrow')

    if (!tooltipBubble.length) {
      tooltipBubble = jQuery('<span class="g-tooltip-bubble" aria-hidden="true"></span>')
      tooltipBtn.append(tooltipBubble)
    }

    if (!tooltipArrow.length) {
      tooltipArrow = jQuery('<span class="g-tooltip-arrow" aria-hidden="true"></span>')
      tooltipBtn.append(tooltipArrow)
    }

    // The tooltip text doubles as the accessible name, unless the control
    // opts out with data-tooltip-keeps-label: then the tooltip can be a word
    // for the eye while aria-label stays the full name.
    const keepsLabel = tooltipBtn.is('[data-tooltip-keeps-label]')

    function setTooltipText(text) {
      const normalizedText = String(text || '')
      tooltipBubble.text(normalizedText)
      tooltipBtn.attr('data-tooltip-text', normalizedText)
      if (normalizedText && !keepsLabel) {
        tooltipBtn.attr('aria-label', normalizedText)
      }
    }

    function clamp(value, min, max) {
      if (max < min) {
        return min
      }
      return Math.max(min, Math.min(value, max))
    }

    function updateTooltipPlacement() {
      const buttonNode = tooltipBtn.get(0)
      const tooltipNode = tooltipBubble.get(0)
      if (!buttonNode || !tooltipNode) {
        return
      }

      const buttonRect = buttonNode.getBoundingClientRect()
      const tooltipRect = tooltipNode.getBoundingClientRect()
      if (!tooltipRect.width || !tooltipRect.height) {
        return
      }

      const viewportWidth = window.innerWidth || document.documentElement.clientWidth
      const viewportHeight = window.innerHeight || document.documentElement.clientHeight
      const adminBar = document.getElementById('wpadminbar')
      let topInset = 0
      if (adminBar) {
        const adminBarRect = adminBar.getBoundingClientRect()
        if (adminBarRect.bottom > 0) {
          topInset = adminBarRect.bottom
        }
      }

      const viewportPadding = 8
      const tooltipGap = 8
      const tooltipArrowSize = 5
      const safeTop = Math.max(viewportPadding, topInset + viewportPadding)

      const requiredVerticalSpace = tooltipRect.height + tooltipGap + tooltipArrowSize
      const requiredHorizontalSpace = tooltipRect.width + tooltipGap + tooltipArrowSize

      const availableTop = buttonRect.top - safeTop
      const availableBottom = viewportHeight - buttonRect.bottom - viewportPadding
      const availableLeft = buttonRect.left - viewportPadding
      const availableRight = viewportWidth - buttonRect.right - viewportPadding

      let placement = 'right'
      if (availableTop >= requiredVerticalSpace) {
        placement = 'top'
      } else if (availableBottom >= requiredVerticalSpace) {
        placement = 'bottom'
      } else if (availableLeft >= requiredHorizontalSpace) {
        placement = 'left'
      } else if (availableRight >= requiredHorizontalSpace) {
        placement = 'right'
      }

      let shiftX = 0
      let shiftY = 0
      if (placement === 'top' || placement === 'bottom') {
        const anchorCenterX = buttonRect.left + (buttonRect.width / 2)
        const minCenterX = viewportPadding + (tooltipRect.width / 2)
        const maxCenterX = viewportWidth - viewportPadding - (tooltipRect.width / 2)
        const clampedCenterX = clamp(anchorCenterX, minCenterX, maxCenterX)
        shiftX = clampedCenterX - anchorCenterX
      } else {
        const anchorCenterY = buttonRect.top + (buttonRect.height / 2)
        const minCenterY = safeTop + (tooltipRect.height / 2)
        const maxCenterY = viewportHeight - viewportPadding - (tooltipRect.height / 2)
        const clampedCenterY = clamp(anchorCenterY, minCenterY, maxCenterY)
        shiftY = clampedCenterY - anchorCenterY
      }

      tooltipBtn.attr('data-tooltip-placement', placement)
      buttonNode.style.setProperty('--g-tooltip-shift-x', shiftX + 'px')
      buttonNode.style.setProperty('--g-tooltip-shift-y', shiftY + 'px')
    }

    function showTooltip(text, autoHideMs = 0, resetText = '') {
      if (typeof text !== 'undefined') {
        setTooltipText(text)
      }
      // Shown first, then placed: a hidden bubble is display: none and has no
      // size to measure. Both happen before the next paint.
      tooltipBtn.addClass('is-tooltip-visible')
      updateTooltipPlacement()
      clearTimeout(tooltipResetTimer)
      if (autoHideMs > 0) {
        tooltipResetTimer = setTimeout(function () {
          if (resetText !== '') {
            setTooltipText(resetText)
          }
          tooltipBtn.removeClass('is-tooltip-visible')
        }, autoHideMs)
      }
    }

    const resolvedDefaultText = String(defaultText || tooltipBtn.data('tooltip-text') || tooltipBtn.attr('aria-label') || '')
    setTooltipText(resolvedDefaultText)
    tooltipBtn.attr('data-tooltip-placement', 'top')

    tooltipBtn.on('mouseenter focus', function () {
      updateTooltipPlacement()
    })

    jQuery(window).on('resize scroll', function () {
      if (tooltipBtn.hasClass('is-tooltip-visible') || tooltipBtn.is(':hover') || tooltipBtn.is(':focus')) {
        updateTooltipPlacement()
      }
    })

    return {
      show: showTooltip,
    }
  }

  // A header menu: More actions (Page::display_overflow_menu()), shown at
  // phone width in place of the items that carry 'overflow', and a split
  // button's chevron menu (Page::print_split_button()). A menu button
  // as the ARIA pattern has it: arrow keys, Home and End move between items,
  // Escape closes and returns to the button, Tab or a click elsewhere closes.
  // An item with data-enrove-menu-proxy presses the real control, which keeps
  // its own state and script; a link item is an ordinary link, re-read from
  // its bar copy (data-enrove-menu-mirror) each time the menu opens; any
  // other button item is bound by its own script.
  function initMenu(root) {
    const toggle = root.querySelector('[data-enrove-menu-toggle]')
    const menu = root.querySelector('[role="menu"]')
    if (!toggle || !menu) {
      return
    }

    function items() {
      return Array.prototype.slice.call(menu.querySelectorAll('[role="menuitem"]'))
    }

    function isOpen() {
      return !menu.hidden
    }

    function syncProxies() {
      items().forEach(function (item) {
        const id = item.getAttribute('data-enrove-menu-proxy')
        const target = id ? document.getElementById(id) : null
        if (id) {
          const off = !target || target.disabled || target.getAttribute('aria-disabled') === 'true'
          item.setAttribute('aria-disabled', off ? 'true' : 'false')
        }

        const mirror = item.getAttribute('data-enrove-menu-mirror')
        const source = mirror ? document.getElementById(mirror) : null
        if (source && source.getAttribute('href')) {
          item.setAttribute('href', source.getAttribute('href'))
        }
      })
    }

    // The bar control an item stands in for, to take focus when the menu
    // goes away under it at a wider width.
    function barControlFor(item) {
      const id = item && (item.getAttribute('data-enrove-menu-proxy') || item.getAttribute('data-enrove-menu-mirror'))
      const control = id ? document.getElementById(id) : null
      if (control && control.offsetParent) {
        return control
      }
      const header = root.closest('.g-page-header')
      const first = header ? Array.prototype.find.call(header.querySelectorAll('a[href], button:not([disabled])'), function (el) {
        return el.offsetParent && !root.contains(el)
      }) : null
      return first || null
    }

    function open(focusLast) {
      syncProxies()
      menu.hidden = false
      toggle.setAttribute('aria-expanded', 'true')
      const list = items()
      // A menu of choices opens on the one in use.
      const current = menu.querySelector('[role="menuitem"][aria-current]')
      const target = focusLast ? list[list.length - 1] : current || list[0]
      if (target) {
        target.focus()
      }
    }

    function close(returnFocus) {
      if (!isOpen()) {
        return
      }
      menu.hidden = true
      toggle.setAttribute('aria-expanded', 'false')
      if (returnFocus) {
        toggle.focus()
      }
    }

    toggle.addEventListener('click', function () {
      if (isOpen()) {
        close(false)
      } else {
        open(false)
      }
    })

    toggle.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault()
        open(event.key === 'ArrowUp')
      }
    })

    // Escape closes from anywhere in the widget, the button included (a
    // screen reader's cursor can rest there while the menu is open).
    root.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && isOpen()) {
        event.preventDefault()
        event.stopPropagation()
        close(true)
      }
    })

    // A press on the menu's padding or edge keeps focus on the item it was on,
    // so the keys go on working.
    menu.addEventListener('mousedown', function (event) {
      if (!event.target.closest('[role="menuitem"]')) {
        event.preventDefault()
      }
    })

    menu.addEventListener('keydown', function (event) {
      const list = items()
      const index = list.indexOf(document.activeElement)
      let next = null

      // Space activates a link item as it does a button item.
      if (event.key === ' ' && document.activeElement && document.activeElement.tagName === 'A') {
        event.preventDefault()
        document.activeElement.click()
        return
      }

      if (event.key === 'ArrowDown') {
        next = list[(index + 1) % list.length]
      } else if (event.key === 'ArrowUp') {
        next = list[(index - 1 + list.length) % list.length]
      } else if (event.key === 'Home') {
        next = list[0]
      } else if (event.key === 'End') {
        next = list[list.length - 1]
      } else if (event.key === 'Tab') {
        close(false)
        return
      }

      if (next) {
        event.preventDefault()
        next.focus()
      }
    })

    // Captured, so it runs before a button item's own handler: focus is back
    // on the menu button by then, and a dialog that item opens returns there.
    menu.addEventListener('click', function (event) {
      const item = event.target.closest('[role="menuitem"]')
      if (!item) {
        return
      }
      if (item.getAttribute('aria-disabled') === 'true') {
        event.preventDefault()
        event.stopPropagation()
        return
      }

      if (item.tagName === 'A') {
        close(false)
        return
      }

      close(true)
      const id = item.getAttribute('data-enrove-menu-proxy')
      const target = id ? document.getElementById(id) : null
      if (target) {
        target.click()
      }
    }, true)

    document.addEventListener('pointerdown', function (event) {
      if (isOpen() && !root.contains(event.target)) {
        close(false)
      }
    })

    root.addEventListener('focusout', function (event) {
      if (isOpen() && event.relatedTarget && !root.contains(event.relatedTarget)) {
        close(false)
      }
    })

    // Crossing phone width hides one of the two menu buttons (More actions
    // when widening, a split button when narrowing); don't leave its menu
    // open behind it.
    if (window.matchMedia) {
      const phone = window.matchMedia('(max-width: 600px)')
      const onChange = function () {
        if (!isOpen() || toggle.offsetParent) {
          return
        }
        const focused = root.contains(document.activeElement) ? document.activeElement : null
        close(false)
        if (focused) {
          const control = barControlFor(focused)
          if (control) {
            control.focus()
          }
        }
      }
      if (phone.addEventListener) {
        phone.addEventListener('change', onChange)
      } else if (phone.addListener) {
        phone.addListener(onChange)
      }
    }
  }

  document.querySelectorAll('[data-enrove-menu]').forEach(initMenu)

  const Enrove = Object.create({
    screenId: settings.screenId || window.ENROVE_SCREEN_ID || '',
    themeId: settings.themeId || window.ENROVE_THEME_ID || null,
    adminPostUrl: settings.adminPostUrl || window.ENROVE_ADMIN_POST_URL || '/wp-admin/admin-post.php',

    isPostPage() {
      return this.screenId === 'enrove_folio_page' && window.ENROVE_POST
    },

    isAddNewPage() {
      const page = new URLSearchParams(window.location.search).get('page')
      return page === 'enrove-add-new' || page === 'enrove-all-folios'
    },

    isFolioPage() {
      const page = new URLSearchParams(window.location.search).get('page')
      return page === 'enrove-folio'
    },

    isThemesPage() {
      const page = new URLSearchParams(window.location.search).get('page')
      return page === 'enrove-themes'
    },

    isPreview() {
      return !!window.ENROVE_IS_PREVIEW
    }
  })

  jQuery('.g-top-bar-tabs .g-folio__nav-tab').click(function () {
    if (!jQuery(this).hasClass('g-folio__nav-tab-active')) {
      jQuery('.g-top-bar-tabs .g-folio__nav-tab').removeClass('g-folio__nav-tab-active')
      jQuery(this).addClass('g-folio__nav-tab-active')

      const tabId = jQuery(this).data('tab-id');

      jQuery('[data-tab-content-id]').css('display', 'none');
      jQuery('[data-tab-content-id="' + tabId + '"]').css('display', 'block');
    }
  })

  function initCollectionTagsCombobox(inputEl) {
    const allTags = JSON.parse(inputEl.dataset.tags || '[]')

    // Wrap input in a relative-positioned container so the dropdown anchors to it
    const wrapper = document.createElement('div')
    wrapper.style.position = 'relative'
    inputEl.parentNode.insertBefore(wrapper, inputEl)
    wrapper.appendChild(inputEl)

    const dropdown = document.createElement('ul')
    dropdown.className = 'g-tag-dropdown'
    wrapper.appendChild(dropdown)

    let activeIndex = -1

    function getCurrentToken() {
      const val = inputEl.value
      const lastComma = val.lastIndexOf(',')
      return lastComma === -1 ? val.trim() : val.slice(lastComma + 1).trim()
    }

    function getAssignedTags() {
      return inputEl.value.split(',').map(t => t.trim().toLowerCase()).filter(Boolean)
    }

    function renderDropdown(token) {
      const assigned = getAssignedTags()
      const lowerToken = token.toLowerCase()

      const matches = allTags.filter(tag => {
        const lowerTag = tag.toLowerCase()
        return lowerTag.includes(lowerToken) && !assigned.includes(lowerTag)
      })

      const hasExactMatch = allTags.some(tag => tag.toLowerCase() === lowerToken)
      const showCreate = token.length > 0 && !hasExactMatch

      dropdown.innerHTML = ''
      activeIndex = -1

      matches.forEach(tag => {
        const li = document.createElement('li')
        li.textContent = tag
        li.dataset.tag = tag
        li.addEventListener('mousedown', e => { e.preventDefault(); selectTag(tag) })
        dropdown.appendChild(li)
      })

      if (showCreate) {
        const li = document.createElement('li')
        li.className = 'g-tag-dropdown__create'
        /* translators: %s: the collection tag the user typed. */
        li.textContent = wp.i18n.sprintf(wp.i18n.__('Create “%s”', 'enrove-folios'), token)
        li.dataset.tag = token
        li.addEventListener('mousedown', e => { e.preventDefault(); selectTag(token) })
        dropdown.appendChild(li)
      }

      dropdown.classList.toggle('is-open', dropdown.children.length > 0)
    }

    function selectTag(tag) {
      const val = inputEl.value
      const lastComma = val.lastIndexOf(',')
      inputEl.value = (lastComma === -1 ? '' : val.slice(0, lastComma + 1) + ' ') + tag + ', '
      closeDropdown()
      inputEl.focus()
      inputEl.dispatchEvent(new Event('input', { bubbles: true }))
    }

    function closeDropdown() {
      dropdown.classList.remove('is-open')
      activeIndex = -1
    }

    function updateActiveItem() {
      Array.from(dropdown.children).forEach((li, i) => {
        li.classList.toggle('is-active', i === activeIndex)
      })
    }

    inputEl.addEventListener('input', () => renderDropdown(getCurrentToken()))
    inputEl.addEventListener('focus', () => renderDropdown(getCurrentToken()))
    inputEl.addEventListener('blur', () => setTimeout(closeDropdown, 150))

    inputEl.addEventListener('keydown', e => {
      const items = dropdown.querySelectorAll('li')
      if (!items.length || !dropdown.classList.contains('is-open')) return

      if (e.key === 'ArrowDown') {
        e.preventDefault()
        activeIndex = Math.min(activeIndex + 1, items.length - 1)
        updateActiveItem()
      } else if (e.key === 'ArrowUp') {
        e.preventDefault()
        activeIndex = Math.max(activeIndex - 1, 0)
        updateActiveItem()
      } else if (e.key === 'Enter' && activeIndex >= 0) {
        e.preventDefault()
        // Quick Edit saves its row on Enter.
        e.stopPropagation()
        // Not the item's text, which for a new tag is a translated label.
        selectTag(items[activeIndex].dataset.tag)
      } else if (e.key === 'Escape') {
        closeDropdown()
      }
    })
  }

  window.enroveInitCollectionTagsCombobox = initCollectionTagsCombobox

  if (Enrove.isFolioPage()) {
    const folioForm = jQuery('form[action*="admin-post.php"]')
      .has('input[name="folio_id"]')
      .has('input[name="enrove_nonce"]')
      .first()

    createAdaptiveTooltip('#g-folio-preview-link')

    const collectionTagsInput = document.getElementById('collection_tags')
    if (collectionTagsInput && collectionTagsInput.dataset.tags !== undefined) {
      initCollectionTagsCombobox(collectionTagsInput)
    }

    if (!folioForm.length) {
      return
    }

    const nonFolioSaveScopeSelector = '#pages-filter, [data-tab-content-id="pages"], [data-theme-kind-control], [data-enrove-view-control]'

    function isWithinNonFolioSaveScope(element) {
      return jQuery(element).closest(nonFolioSaveScopeSelector).length > 0
    }

    let autosaveTimer = null
    let isManualSave = false
    let lastAutosaveHash = ''
    const saveIndicatorAutoHideMs = 3000
    // Saving, then Saved or the failure, in the one toast stack every Enrove
    // notification uses: one pill, rewritten in place as the save runs.
    const saveStatus = typeof window.enroveStatusToast === 'function' ? window.enroveStatusToast() : null
    const saveStatusTypes = { saving: 'info', saved: 'success', error: 'error' }

    function setSaveStatus(state, message, autoHideMs = 0) {
      if (!saveStatus) {
        return
      }

      saveStatus.set(message, saveStatusTypes[state] || 'info', autoHideMs)
    }

    function getFields() {
      const fields = {}

      if (!folioForm.length) {
        return fields
      }

      folioForm.find('input, select, textarea').each(function () {
        const field = jQuery(this)
        const name = String(field.attr('name') || '')
        if (!name || name === 'action' || isWithinNonFolioSaveScope(field)) {
          return
        }

        if (field.is(':disabled')) {
          return
        }

        const tagName = (this.tagName || '').toLowerCase()
        if (tagName === 'input') {
          const type = String(field.attr('type') || 'text').toLowerCase()
          if (['submit', 'button', 'image', 'reset', 'file'].indexOf(type) !== -1) {
            return
          }

          if ((type === 'checkbox' || type === 'radio') && !field.is(':checked')) {
            return
          }
        }

        fields[name] = field.val()
      })

      if (!fields.folio_id) {
        const urlParams = new URLSearchParams(window.location.search)
        const folioId = urlParams.get('folio_id')
        if (folioId) {
          fields.folio_id = folioId
        }
      }

      return fields
    }

    // Save is live only while the form differs from what the server last
    // stored — by an autosave, a manual save or a publish — the same rule as
    // the Settings forms (enrove-form-state.js). The revision note is left out:
    // Save does not store it, only Publish reads it.
    const saveButton = jQuery('button[value="save_enrove_folio_manual"]').first()
    let isSaveBusy = false

    function savedStateOf(fields) {
      const state = Object.assign({}, fields)
      delete state.enrove_nonce
      delete state.proposal_revision_note
      return JSON.stringify(state)
    }

    let lastSavedState = ''

    function refreshSaveButton() {
      if (!saveButton.length) {
        return
      }

      const isSaved = savedStateOf(getFields()) === lastSavedState
      const idle = isSaveBusy || isSaved
      saveButton.toggleClass('disabled', idle)
      saveButton.attr('aria-disabled', idle ? 'true' : 'false')
      document.dispatchEvent(new CustomEvent('enrove:folio-state', { detail: { isSaved: isSaved } }))
    }

    function ajax(status, options = {}) {
      const shouldReload = !!options.reload
      const reloadDelayMs = Number(options.reloadDelayMs || 0)
      const shouldUpdatePermalink = !!options.updatePermalink
      const silent = !!options.silent
      const savingText = options.savingText || wp.i18n.__('Saving...', 'enrove-folios')
      const savedText = options.savedText || wp.i18n.__('Saved', 'enrove-folios')
      const errorText = options.errorText || wp.i18n.__('Save failed', 'enrove-folios')
      const fields = getFields()
      const sentState = savedStateOf(fields)
      const nonce = fields.enrove_nonce || folioForm.find('input[name="enrove_nonce"]').first().val()

      if (!fields.folio_id || !nonce) {
        setSaveStatus('error', 'Save failed', saveIndicatorAutoHideMs)
        if (!silent) {
          // eslint-disable-next-line no-console
          console.error('Enrove save failed: missing folio_id or nonce.')
        }
        return jQuery.Deferred().reject().promise()
      }

      setSaveStatus('saving', savingText)

      return jQuery.ajax({
        url: Enrove.adminPostUrl,
        method: 'post',
        data: Object.assign({
          action: status,
          enrove_nonce: nonce
        }, fields),
        dataType: 'json',
      }).done(function (result) {
        if (result && result.code === 0) {
          setSaveStatus('saved', savedText, saveIndicatorAutoHideMs)
          lastSavedState = sentState
          refreshSaveButton()
          document.dispatchEvent(new CustomEvent('enrove:folio-saved', { detail: { themeId: String(fields.theme_id || '') } }))

          if (shouldUpdatePermalink && result.slug) {
            jQuery('#permalink').val(result.slug)
          }

          if (result.copy_link) {
            jQuery('#g-copy-folio-link').data('copy-link', result.copy_link)
            // copy_link is the public URL, sent only for a published folio,
            // whose View link opens the same address: a renamed slug moves it.
            jQuery('#g-folio-preview-link').attr('href', result.copy_link)
          }

          if (shouldReload) {
            if (reloadDelayMs > 0) {
              setTimeout(function () {
                location.reload()
              }, reloadDelayMs)
            } else {
              location.reload()
            }
          }
        } else if (!silent) {
          setSaveStatus('error', errorText, saveIndicatorAutoHideMs)
          // eslint-disable-next-line no-console
          console.error('Enrove save failed.', result)
        } else {
          setSaveStatus('error', errorText, saveIndicatorAutoHideMs)
        }
      }).fail(function (xhr) {
        setSaveStatus('error', errorText, saveIndicatorAutoHideMs)
        if (!silent) {
          // eslint-disable-next-line no-console
          console.error('Enrove save request failed.', xhr)
        }
      })
    }

    // A tag still being typed: saving now would create one from half its name.
    function isTypingTag() {
      return !!collectionTagsInput && document.activeElement === collectionTagsInput
        && collectionTagsInput.value.split(',').pop().trim() !== ''
    }

    if (collectionTagsInput) {
      collectionTagsInput.addEventListener('blur', function () {
        if (savedStateOf(getFields()) !== lastSavedState) {
          scheduleAutoSave('field-change')
        }
      })
    }

    function scheduleAutoSave(reason) {
      // The Customize tab shows its choices before they are saved, so it waits for Save.
      if (!folioForm.length || isManualSave || folioForm.is('[data-enrove-manual-save]')) {
        return
      }

      clearTimeout(autosaveTimer)

      // A theme is one choice, not typing to wait for, and its tab shows once it is saved.
      const delay = reason === 'theme' ? 0 : (reason === 'title-blur' ? 120 : 800)
      autosaveTimer = setTimeout(function () {
        // Leaving the field, or finishing the tag, saves this and what waited with it.
        if (isTypingTag()) {
          return
        }

        const fields = getFields()
        const payloadHash = JSON.stringify(fields)

        if (payloadHash === lastAutosaveHash && reason !== 'title-blur') {
          return
        }

        ajax('auto_save_enrove_folio', {
          reload: false,
          updatePermalink: reason === 'title-blur',
          silent: true,
          savingText: wp.i18n.__('Saving draft...', 'enrove-folios'),
          savedText: wp.i18n.__('Draft saved', 'enrove-folios'),
          errorText: wp.i18n.__('Autosave failed', 'enrove-folios')
        }).done(function (result) {
          if (result && result.code === 0) {
            lastAutosaveHash = payloadHash
            if (result.slug && reason === 'title-blur') {
              jQuery('#permalink').val(result.slug)
            }
          }
        })
      }, delay)
    }

    jQuery('#title').on('blur', function () {
      // Save automatically and refresh permalink after title changes.
      scheduleAutoSave('title-blur')
    })

    if (folioForm.length) {
      folioForm.on('input change', 'input, select, textarea', function () {
        if (window.enroveHideToggletip && !isWithinNonFolioSaveScope(this)) {
          // They are editing again; whatever the last press was told has
          // served its purpose.
          window.enroveHideToggletip()
        }
        refreshSaveButton()

        const name = this.name || ''
        if (!name || name === 'enrove_nonce' || name === 'folio_id' || name === 'action' || name === 'permalink' || name === 'proposal_revision_note') {
          return
        }

        if (isWithinNonFolioSaveScope(this)) {
          return
        }

        if (name === 'title') {
          return
        }

        scheduleAutoSave(name === 'theme_id' ? 'theme' : 'field-change')
      })
    }

    // Publish and Unpublish change every page's status too, so the header
    // button asks first (Folio::display_publish_dialog()); the dialog's
    // confirm runs the save the button would have.
    const publishDialogEl = document.getElementById('g-publish-modal')
    let publishDialog = null
    let pendingPublishBtn = null

    if (publishDialogEl) {
      publishDialogEl.addEventListener('click', function (e) {
        const target = e.target instanceof Element ? e.target : null
        if (!target || !publishDialog) {
          return
        }
        if (target.closest('[data-enrove-publish-close]')) {
          pendingPublishBtn = null
          publishDialog.close()
        } else if (target.closest('[data-enrove-publish-go]')) {
          const btn = pendingPublishBtn
          pendingPublishBtn = null
          publishDialog.close()
          if (btn) {
            runPublish(btn)
          }
        }
      })
    }

    jQuery('button[value="save_enrove_folio"], button[value="save_enrove_folio_unpublish"]').click(function (e) {
      e.preventDefault()
      const publishBtn = jQuery(this)

      if (publishDialogEl && publishBtn.is('[data-enrove-publish-confirm]') && typeof window.enroveDialog === 'function') {
        publishDialog = publishDialog || window.enroveDialog(publishDialogEl, {
          onClose: function () {
            pendingPublishBtn = null
          }
        })
        pendingPublishBtn = publishBtn
        publishDialog.open()
        return
      }

      runPublish(publishBtn)
    })

    function runPublish(publishBtn) {
      const action = publishBtn.val()
      const isUnpublish = action === 'save_enrove_folio_unpublish'
      const originalLabel = publishBtn.text()
      // A user who cannot publish gets Submit for Review, with its own labels.
      const savingLabel = publishBtn.data('saving-text') || (isUnpublish ? wp.i18n.__('Unpublishing...', 'enrove-folios') : wp.i18n.__('Publishing...', 'enrove-folios'))
      const savedLabel = publishBtn.data('saved-text') || (isUnpublish ? wp.i18n.__('Unpublished', 'enrove-folios') : wp.i18n.__('Published', 'enrove-folios'))
      const errorLabel = publishBtn.data('error-text') || (isUnpublish ? wp.i18n.__('Unpublish failed', 'enrove-folios') : wp.i18n.__('Publish failed', 'enrove-folios'))

      isManualSave = true
      clearTimeout(autosaveTimer)
      publishBtn.text(savingLabel)
      ajax(action, {
        reload: true,
        reloadDelayMs: saveIndicatorAutoHideMs,
        updatePermalink: true,
        savingText: savingLabel,
        savedText: savedLabel,
        errorText: errorLabel
      }).done(function (result) {
        if (result && result.code !== 0 && result.message && window.enroveShowToggletip) {
          window.enroveShowToggletip(publishBtn[0], { message: result.message, type: 'error', duration: 8000 })
        }
      }).always(function () {
        isManualSave = false
        publishBtn.text(originalLabel)
      })
    }

    jQuery('button[value="save_enrove_folio_manual"], button[value="save_enrove_folio_draft"]').click(function (e) {
      const saveBtn = jQuery(this)
      const action = saveBtn.val()
      const originalLabel = saveBtn.text()

      e.preventDefault()

      if (saveBtn.attr('aria-disabled') === 'true') {
        if (!isSaveBusy && window.enroveShowToggletip) {
          window.enroveShowToggletip(this, {
            message: String(saveBtn.data('enrove-save-idle') || ''),
            type: 'info',
            duration: 4000
          })
        }
        return
      }

      isManualSave = true
      clearTimeout(autosaveTimer)
      saveBtn.text(wp.i18n.__('Saving...', 'enrove-folios'))
      // Switched off while in flight, so a double press cannot save twice.
      isSaveBusy = true
      refreshSaveButton()
      ajax(action, {
        reload: false,
        updatePermalink: true,
        savingText: wp.i18n.__('Saving...', 'enrove-folios'),
        savedText: wp.i18n.__('Saved', 'enrove-folios'),
        errorText: wp.i18n.__('Save failed', 'enrove-folios')
      }).always(function () {
        isManualSave = false
        isSaveBusy = false
        saveBtn.text(originalLabel)
        refreshSaveButton()
      })
    })

    // The baseline is taken once the rest of this handler has run, so a field
    // an initialiser below adjusts on load does not count as an edit.
    setTimeout(function () {
      lastSavedState = savedStateOf(getFields())
      refreshSaveButton()
    }, 0)

    // Coming back to the editor from the browser's cache: the fields may hold
    // values the server never saw, so the state has to be worked out again.
    window.addEventListener('pageshow', function (event) {
      if (event.persisted) {
        isSaveBusy = false
        refreshSaveButton()
      }
    })

    const copyLinkBtn = jQuery('#g-copy-folio-link')
    if (copyLinkBtn.length) {
      const copyTooltipText = String(copyLinkBtn.data('copy-text') || wp.i18n.__('Copy link', 'enrove-folios'))
      const copiedTooltipText = String(copyLinkBtn.data('copied-text') || wp.i18n.__('Copied', 'enrove-folios'))
      const copyTooltip = createAdaptiveTooltip(copyLinkBtn, copyTooltipText)

      function fallbackCopy(text) {
        const textArea = document.createElement('textarea')
        textArea.value = text
        textArea.setAttribute('readonly', '')
        textArea.style.position = 'absolute'
        textArea.style.left = '-9999px'

        document.body.appendChild(textArea)
        textArea.select()

        try {
          return document.execCommand('copy')
        } catch (error) {
          return false
        } finally {
          document.body.removeChild(textArea)
        }
      }

      function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
          return navigator.clipboard.writeText(text)
        }

        if (fallbackCopy(text)) {
          return Promise.resolve()
        }

        return Promise.reject(new Error('copy_failed'))
      }

      copyLinkBtn.on('click', function (event) {
        event.preventDefault()

        const linkToCopy = String(copyLinkBtn.data('copy-link') || '').trim()
        if (!linkToCopy) {
          return
        }

        // Pressed from the More actions menu at phone width, the button itself
        // is hidden, so its tooltip would be too: say it in a toast instead.
        const inMenu = !copyLinkBtn.is(':visible')

        copyText(linkToCopy).then(function () {
          if (inMenu && typeof window.enroveShowToast === 'function') {
            window.enroveShowToast(copiedTooltipText, 'success', 2400)
          } else if (copyTooltip) {
            copyTooltip.show(copiedTooltipText, 1800, copyTooltipText)
          }
        }).catch(function () {
          if (inMenu && typeof window.enroveShowToast === 'function') {
            window.enroveShowToast(wp.i18n.__('The link could not be copied.', 'enrove-folios'), 'error')
          } else if (copyTooltip) {
            copyTooltip.show(copyTooltipText, 1200, copyTooltipText)
          }
        })
      })
    }

    function bindMediaSelector(options) {
      const openButton = jQuery(options.openButton)
      if (!openButton.length) {
        return
      }

      openButton.click(function (event) {
        event.preventDefault()
        const customUploader = wp.media({
          title: wp.i18n.__('Select image', 'enrove-folios'),
          button: {
            text: wp.i18n.__('Select', 'enrove-folios')
          },
          multiple: false
        })

        customUploader.on('select', function () {
          const attachment = customUploader.state().get('selection').first().toJSON()
          jQuery(options.hiddenInput).val(attachment.id).trigger('change')
          jQuery(options.previewImage).attr('src', attachment.url)
          if (options.onChange) {
            options.onChange(true)
          }
        })

        customUploader.open()
      })

      const defaultButton = jQuery(options.defaultButton)
      if (!defaultButton.length) {
        return
      }

      defaultButton.click(function () {
        jQuery(options.hiddenInput).val('').trigger('change')
        const defaultUrl = jQuery(this).data('default-url')
        jQuery(options.previewImage).attr('src', defaultUrl)
        if (options.onChange) {
          options.onChange(false)
        }
      })
    }

    bindMediaSelector({
      openButton: '#feature-image',
      hiddenInput: '#feature-media-id',
      previewImage: '#feature-preview',
      defaultButton: '#use-default-image'
    })

    bindMediaSelector({
      openButton: '#logo-image',
      hiddenInput: '#logo-media-id',
      previewImage: '#logo-preview',
      defaultButton: '#use-default-logo',
      // With no logo the frame holds a placeholder, so there is nothing to
      // replace or remove.
      onChange: function (hasLogo) {
        const selectButton = jQuery('#logo-image')
        selectButton.text(hasLogo ? wp.i18n.__('Replace logo', 'enrove-folios') : wp.i18n.__('Select logo', 'enrove-folios'))
        jQuery('#use-default-logo').toggleClass('hidden', !hasLogo)
        if (!hasLogo) {
          selectButton.trigger('focus')
        }
      }
    })

    // Client logo: stores URL instead of attachment ID.
    ;(function () {
      const selectBtn = jQuery('#g-client-logo-select')
      if (!selectBtn.length) {
        return
      }

      const hiddenInput = jQuery('#proposal_client_logo_url')
      const previewImg = jQuery('#g-client-logo-preview')
      const previewFrame = jQuery('#g-client-logo-preview-frame')
      const removeBtn = jQuery('#g-client-logo-remove')

      function showPreview(url) {
        previewImg.attr('src', url)
        previewFrame.removeClass('hidden')
        removeBtn.removeClass('hidden')
        selectBtn.text(wp.i18n.__('Replace logo', 'enrove-folios'))
      }

      function clearPreview() {
        hiddenInput.val('').trigger('change')
        previewFrame.addClass('hidden')
        removeBtn.addClass('hidden')
        selectBtn.text(wp.i18n.__('Select logo', 'enrove-folios'))
      }

      selectBtn.on('click', function (e) {
        e.preventDefault()
        var uploader = wp.media({
          title: wp.i18n.__('Select client logo', 'enrove-folios'),
          button: { text: wp.i18n.__('Use this logo', 'enrove-folios') },
          multiple: false,
          library: { type: 'image' }
        })

        uploader.on('select', function () {
          var attachment = uploader.state().get('selection').first().toJSON()
          hiddenInput.val(attachment.url).trigger('change')
          showPreview(attachment.url)
        })

        uploader.open()
      })

      removeBtn.on('click', function () {
        clearPreview()
      })
    })()

    function bindProposalInformationModal() {
      const modal = jQuery('#g-proposal-info-modal')
      if (!modal.length) {
        return {
          close: function () {},
          syncSummary: function () {}
        }
      }

      const openButtons = jQuery('[data-g-proposal-info-open]')
      const closeButtons = jQuery('[data-g-proposal-info-close]')
      const body = jQuery('body')
      let previousBodyOverflow = ''
      let activeTrigger = null

      function syncProposalSummary() {
        jQuery('[data-g-proposal-summary-source]').each(function () {
          const summaryItem = jQuery(this)
          const sourceSelector = String(summaryItem.data('g-proposal-summary-source') || '')
          if (!sourceSelector) {
            return
          }

          const sourceField = jQuery(sourceSelector).first()
          if (!sourceField.length) {
            return
          }

          const summaryType = String(summaryItem.data('summary-type') || '')
          let value = ''

          if (summaryType === 'boolean') {
            const trueLabel = String(summaryItem.data('true-label') || wp.i18n.__('Yes', 'enrove-folios'))
            const falseLabel = String(summaryItem.data('false-label') || wp.i18n.__('No', 'enrove-folios'))
            value = sourceField.is(':checked') ? trueLabel : falseLabel
          } else {
            value = String(sourceField.val() || '').trim()
            if (!value) {
              value = String(summaryItem.data('empty-label') || wp.i18n.__('Not set', 'enrove-folios'))
            }
          }

          summaryItem.text(value)
        })
      }

      function openModal() {
        if (!modal.hasClass('hidden')) {
          return
        }

        activeTrigger = jQuery(document.activeElement)
        previousBodyOverflow = body.css('overflow')
        body.css('overflow', 'hidden')
        modal.removeClass('hidden').css('display', 'flex').attr('aria-hidden', 'false')

        window.requestAnimationFrame(function () {
          const firstFocusable = modal.find('input:not([type="hidden"]), select, textarea, button').filter(':visible').first()
          if (firstFocusable.length) {
            firstFocusable.trigger('focus')
          }
        })
      }

      function closeModal() {
        if (modal.hasClass('hidden')) {
          return
        }

        modal.addClass('hidden').css('display', 'none').attr('aria-hidden', 'true')
        body.css('overflow', previousBodyOverflow)
        if (activeTrigger && activeTrigger.length) {
          activeTrigger.trigger('focus')
        }
      }

      openButtons.on('click', function (event) {
        event.preventDefault()
        openModal()
      })

      closeButtons.on('click', function (event) {
        event.preventDefault()
        closeModal()
      })

      jQuery(document).on('keydown.gProposalInfo', function (event) {
        if (event.key !== 'Escape' || modal.hasClass('hidden')) {
          return
        }

        event.preventDefault()
        closeModal()
      })

      jQuery(document).on('input.gProposalSummary change.gProposalSummary', '#g-proposal-info-modal input, #g-proposal-info-modal select, #g-proposal-info-modal textarea', function () {
        syncProposalSummary()
      })

      syncProposalSummary()

      return {
        close: closeModal,
        syncSummary: syncProposalSummary
      }
    }

    const proposalInformationModal = bindProposalInformationModal()

    function bindVersionHistoryModal() {
      const modal = jQuery('#g-version-history-modal')
      if (!modal.length) {
        return {
          close() {}
        }
      }

      let lastFocusedElement = null

      function openModal() {
        if (!modal.hasClass('hidden')) {
          return
        }

        lastFocusedElement = document.activeElement
        modal.removeClass('hidden').attr('aria-hidden', 'false')

        window.requestAnimationFrame(function () {
          const firstFocusable = modal.find('button').filter(':visible').first()
          if (firstFocusable.length) {
            firstFocusable.trigger('focus')
          }
        })
      }

      function closeModal() {
        if (modal.hasClass('hidden')) {
          return
        }

        modal.addClass('hidden').attr('aria-hidden', 'true')

        if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
          lastFocusedElement.focus()
        }
      }

      jQuery(document).on('click.gVersionHistoryOpen', '[data-version-history-open]', function (event) {
        event.preventDefault()
        openModal()
      })

      jQuery(document).on('click.gVersionHistoryClose', '[data-version-history-close]', function (event) {
        event.preventDefault()
        closeModal()
      })

      jQuery(document).on('keydown.gVersionHistory', function (event) {
        if (event.key !== 'Escape' || modal.hasClass('hidden')) {
          return
        }

        event.preventDefault()
        closeModal()
      })

      return {
        close: closeModal
      }
    }

    const versionHistoryModal = bindVersionHistoryModal()

    function bindThemePickerModal() {
      const modal = jQuery('#g-theme-picker-modal')
      if (!modal.length) {
        return {
          open() {},
          close() {},
          stage() {}
        }
      }

      const modalEl = modal[0]
      const activeInput = jQuery('#g-active-theme-id')
      const pickScreen = modal.find('[data-theme-switch-pick]')
      const applyButton = modal.find('[data-theme-switch-apply]')
      const confirmBox = modal.find('[data-theme-switch-confirm]')
      const title = modal.find('#g-theme-picker-modal-title')
      const pickTitle = title.text().trim()
      let lastFocusedElement = null
      let stagedThemeId = ''

      // What readers lose between a folio theme and a WordPress theme, either
      // way (Folio::get_theme_kind_impact()).
      let kindImpact = {}
      try {
        kindImpact = JSON.parse(modal.attr('data-theme-kind-impact') || '{}') || {}
      } catch (error) {
        kindImpact = {}
      }

      // Pages whose blocks belong to each theme, as finished sentences keyed
      // by the theme being left (Folio::get_theme_switch_impact()).
      let blockImpact = {}
      try {
        blockImpact = JSON.parse(modal.attr('data-theme-switch-impact') || '{}') || {}
      } catch (error) {
        blockImpact = {}
      }

      function currentThemeId() {
        return String(activeInput.val() || '')
      }

      function findCard(themeId) {
        return modal.find('.g-folio__theme-option').filter(function () {
          return String(jQuery(this).data('theme-id')) === themeId
        }).first()
      }

      // A theme that can no longer be chosen has no card; the Setup tab names it.
      function themeName(themeId) {
        const name = findCard(themeId).data('theme-name')
        return String(name || (themeId === currentThemeId() ? jQuery('[data-theme-summary-name]').first().text() : themeId))
      }

      function fillName(attribute, themeId) {
        return String(confirmBox.attr(attribute) || '').replace(/%(1\$)?s/, themeName(themeId))
      }

      // The Proposal tab's fields when the tab is on the page — they hold what
      // was typed or cleared since load, and autosave keeps it — otherwise
      // what was stored. The tab is only rendered for a folio that loaded on
      // Enrove Proposal.
      function hasProposalDetails() {
        const names = String(confirmBox.attr('data-proposal-detail-fields') || '').split(',')
        const fields = activeInput.closest('form').find(names.map(function (name) {
          return '[name="' + name + '"]'
        }).join(','))

        if (!fields.length) {
          return confirmBox.attr('data-proposal-details-stored') === '1'
        }

        return fields.toArray().some(function (field) {
          return !field.disabled && String(jQuery(field).val() || '').trim() !== ''
        })
      }

      // What leaving themeId takes off the folio, one sentence per line.
      function impactOfLeaving(themeId) {
        const leavesWordPress = isWordPressTheme(themeId)
        const items = leavesWordPress === isWordPressTheme(stagedThemeId)
          ? []
          : (kindImpact[leavesWordPress ? 'to_folio' : 'to_wordpress'] || []).slice()
        if (Array.isArray(blockImpact[themeId])) {
          items.push.apply(items, blockImpact[themeId])
        }
        if (themeId === 'enrove-proposal' && hasProposalDetails()) {
          items.push(String(confirmBox.attr('data-proposal-details') || ''))
        }
        return items
      }

      // Each screen slides in from the side it sits on: the confirm from the
      // right, the grid back from the left. Restarted by class, so it runs
      // every time rather than only on the first show.
      function enterScreen(screen, className) {
        const el = screen[0]
        el.classList.remove('is-entering-forward', 'is-entering-back')
        void el.offsetWidth
        el.classList.add(className)
      }

      function showPickScreen(animate) {
        confirmBox.prop('hidden', true).css('min-height', '')
        pickScreen.prop('hidden', false)
        title.text(pickTitle)
        if (animate) {
          enterScreen(pickScreen, 'is-entering-back')
        }
      }

      // The confirm screen stands where the grid was and takes its height, so
      // the dialog neither jumps nor grows to ask.
      function showConfirmScreen(leaving, items) {
        const pickHeight = pickScreen.outerHeight()

        confirmBox.find('[data-theme-switch-from-thumb]').attr('src', String(findCard(leaving).data('theme-thumbnail-url') || ''))
        confirmBox.find('[data-theme-switch-from-name]').text(themeName(leaving))
        confirmBox.find('[data-theme-switch-to-thumb]').attr('src', String(findCard(stagedThemeId).data('theme-thumbnail-url') || ''))
        confirmBox.find('[data-theme-switch-to-name]').text(themeName(stagedThemeId))

        confirmBox.find('[data-theme-switch-confirm-lead]').text(fillName('data-lead', leaving))
        const list = confirmBox.find('[data-theme-switch-confirm-list]').empty()
        items.forEach(function (item) {
          list.append(jQuery('<li>').text(item))
        })
        confirmBox.find('[data-theme-switch-confirm-note]').text(fillName('data-note', leaving))
        title.text(fillName('data-title', stagedThemeId))

        pickScreen.prop('hidden', true)
        confirmBox.css('min-height', pickHeight ? pickHeight + 'px' : '').prop('hidden', false)
        enterScreen(confirmBox, 'is-entering-forward')
        confirmBox.find('[data-theme-switch-back]').trigger('focus')
      }

      // Back keeps the staged card, so the choice can be changed rather than
      // made again.
      function backToPick() {
        showPickScreen(true)
        const stagedCard = findCard(stagedThemeId)
        if (stagedCard.length) {
          stagedCard.trigger('focus')
        }
      }

      // Picking a card only stages it. theme_id autosaves the moment it
      // changes, so nothing reaches it until Switch theme, and the confirm.
      function stage(themeId) {
        stagedThemeId = themeId
        applyButton.prop('disabled', themeId === currentThemeId())
        showPickScreen()
      }

      // Each kind keeps its own selection, so what Switch theme would do is
      // always the card in view; with none, there is nothing to switch to.
      modal.on('enrove:theme-kind', function () {
        const card = visibleSelectedCard(modal)
        stagedThemeId = card.length ? String(card.data('theme-id')) : currentThemeId()
        applyButton.prop('disabled', stagedThemeId === currentThemeId())
      })

      function apply() {
        const themeId = stagedThemeId
        closeModal()
        if (themeId && themeId !== currentThemeId()) {
          activeInput.val(themeId).trigger('change')
        }
      }

      function requestApply() {
        const leaving = currentThemeId()
        if (!stagedThemeId || stagedThemeId === leaving) {
          closeModal()
          return
        }

        const items = impactOfLeaving(leaving)
        if (!items.length) {
          apply()
          return
        }

        showConfirmScreen(leaving, items)
      }

      // Same open/close as the Add New dialog, whose shell this one borrows:
      // [hidden] keeps it out of the tab order, .is-open runs the fade.
      function openModal() {
        if (modalEl.classList.contains('is-open')) {
          return
        }

        lastFocusedElement = document.activeElement
        const current = currentThemeId()
        const currentCard = findCard(current)
        modal.find('.g-folio__themes').each(function () {
          clearThemeCards(this)
        })
        if (currentCard.length) {
          markThemeCardSelected(currentCard, false)
        }
        showThemeKind(modal, isWordPressTheme(current) ? 'wordpress' : 'folio')
        stage(current)

        modalEl.removeAttribute('hidden')
        window.requestAnimationFrame(function () {
          modalEl.classList.add('is-open')
          const firstFocusable = currentCard.length ? currentCard : modal.find('.g-add-new-modal__close')
          firstFocusable.trigger('focus')
        })
      }

      function closeModal() {
        if (!modalEl.classList.contains('is-open')) {
          return
        }

        modalEl.classList.remove('is-open')
        hideAfterFade(modalEl)

        if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
          lastFocusedElement.focus()
        }
      }

      jQuery(document).on('click.gThemePickerOpen', '[data-theme-picker-open]', function () {
        openModal()
      })

      jQuery(document).on('click.gThemePickerClose', '[data-theme-picker-close]', function () {
        closeModal()
      })

      applyButton.on('click', requestApply)
      confirmBox.on('click', '[data-theme-switch-confirm-apply]', apply)
      confirmBox.on('click', '[data-theme-switch-back]', backToPick)

      // Escape belongs to the theme preview while it is open over this dialog.
      jQuery(document).on('keydown.gThemePicker', function (event) {
        if (event.key !== 'Escape' || !modalEl.classList.contains('is-open')) {
          return
        }
        if (jQuery('.g-tpp-overlay.is-open').length) {
          return
        }

        event.preventDefault()
        closeModal()
      })

      return {
        open: openModal,
        close: closeModal,
        stage: stage
      }
    }

    const themePickerModal = bindThemePickerModal()

    function syncSelectedThemeSummary() {
      const activeThemeId = String(jQuery('#g-active-theme-id').val() || '')
      if (!activeThemeId) {
        return
      }

      const selectedOption = jQuery('#g-theme-picker-modal .g-folio__theme-option[data-theme-id="' + activeThemeId + '"]').first()
      if (!selectedOption.length) {
        return
      }

      markThemeCardSelected(selectedOption, false)

      jQuery('[data-theme-summary-name]').text(String(selectedOption.data('theme-name') || ''))
      jQuery('[data-theme-summary-description]').text(String(selectedOption.data('theme-description') || ''))
    }

    let savedThemeId = String(jQuery('#g-active-theme-id').val() || '')

    function syncThemeSpecificCustomizationFields() {
      const activeThemeId = String(jQuery('#g-active-theme-id').val() || '')
      // Customize has no such field. The page came with what the folio's theme
      // uses, and nothing there changes the theme.
      if (!activeThemeId) {
        return
      }

      jQuery('[data-theme-target]').each(function () {
        const targetThemeId = String(jQuery(this).data('theme-target') || '')
        if (!targetThemeId) {
          return
        }

        // A theme's tab is a page of its own, which the server has only once
        // the folio is saved with that theme.
        setThemeSectionVisibility(this, activeThemeId === targetThemeId && savedThemeId === targetThemeId)
      })

      jQuery('[data-theme-hide-on]').each(function () {
        const hideThemeId = String(jQuery(this).data('theme-hide-on') || '')
        if (!hideThemeId) {
          return
        }

        setThemeSectionVisibility(this, activeThemeId !== hideThemeId)
      })

      if (activeThemeId !== 'enrove-proposal') {
        proposalInformationModal.close()
        versionHistoryModal.close()
      } else {
        proposalInformationModal.syncSummary()
      }
    }

    syncThemeSpecificCustomizationFields()
    syncSelectedThemeSummary()

    // To or from a WordPress theme, the Setup tab, the header and the Pages tab
    // all differ, so the page is loaded again once the change is saved.
    function saveThemeAndReload(field) {
      clearTimeout(autosaveTimer)
      isManualSave = true
      const themeId = field.value
      const restore = function () {
        isManualSave = false
        field.value = savedThemeId
        refreshSaveButton()
      }

      ajax('auto_save_enrove_folio', {
        reload: true,
        savingText: wp.i18n.__('Switching theme…', 'enrove-folios'),
        savedText: wp.i18n.__('Theme switched', 'enrove-folios'),
        errorText: wp.i18n.__('Theme not switched', 'enrove-folios')
      }).done(function (result) {
        if (result && result.code === 0) {
          savedThemeId = themeId
        } else {
          restore()
        }
      }).fail(restore)
    }

    jQuery('#g-active-theme-id').on('change', function (event) {
      if (isWordPressTheme(this.value) || isWordPressTheme(savedThemeId)) {
        // The form's own change handler would autosave as well.
        event.stopPropagation()
        saveThemeAndReload(this)
        return
      }
      syncThemeSpecificCustomizationFields()
      syncSelectedThemeSummary()
    })

    document.addEventListener('enrove:folio-saved', function (event) {
      const themeId = event.detail ? event.detail.themeId : ''
      if (themeId && themeId !== savedThemeId) {
        savedThemeId = themeId
        syncThemeSpecificCustomizationFields()
      }
    })

    bindThemeCards(function (card) {
      themePickerModal.stage(String(card.data('theme-id') || ''))
    })
  }

  if (Enrove.isAddNewPage()) {
    function syncAddNewThemeSpecificFields(themeId) {
      const activeThemeId = String(themeId || '')

      jQuery('[data-add-new-theme-target]').each(function () {
        const targetThemeId = String(jQuery(this).data('add-new-theme-target') || '')
        if (!targetThemeId) {
          return
        }

        setThemeSectionVisibility(this, activeThemeId === targetThemeId)
      })
    }

    const addNewForm = jQuery('#g-add-new-theme-id').closest('form')

    function chooseNewTheme(card) {
      const selectedThemeId = card.length ? String(card.data('theme-id')) : ''

      jQuery('#g-add-new-theme-id').val(selectedThemeId)
      addNewForm.find('button[type="submit"]').prop('disabled', selectedThemeId === '')
      syncAddNewThemeSpecificFields(selectedThemeId)
    }

    bindThemeCards(chooseNewTheme)
    addNewForm.on('enrove:theme-kind', function () {
      chooseNewTheme(visibleSelectedCard(addNewForm))
    })

    const initialSelectedCard = jQuery(themeCardSelector + '[aria-checked="true"]').first()
    if (initialSelectedCard.length) {
      syncAddNewThemeSpecificFields(initialSelectedCard.data('theme-id'))
    } else {
      syncAddNewThemeSpecificFields(jQuery('[name="themeId"]').val())
    }
  }

  if (Enrove.isPreview()) {
    // Past the first screenful the top bar goes opaque. This used to write two
    // literal rgba() values as inline styles, which beat the stylesheet on the
    // element itself: the bar ignored --folio-overlay and no theme could
    // restyle either state. It now toggles a class and the colours live in the
    // theme CSS.
    //
    // A theme whose own JS paints the bar opts out on the bar itself with
    //
    //   data-enrove-navbar="own"
    //
    // This used to be a hardcoded `.closest('.gn-page, .gp-page')` filter —
    // shared code naming two themes' private class prefixes, which a sixth
    // theme could neither join nor leave without editing this file.
    function setNavBarBackgroundColor() {
      jQuery('.g-folio__theme-page-nav-bar')
        .not('[data-enrove-navbar="own"]')
        .toggleClass('is-scrolled', window.scrollY > 96)
    }

    setNavBarBackgroundColor()

    // The same opt-out, for a sharper reason: a theme that binds this button in
    // its own JS and toggles `.visible` from its current state would, with both
    // handlers bound, toggle twice per click and never open the panel. Such a
    // theme declares
    //
    //   data-enrove-nav-toggle="own"
    //
    // on the button. Opting out is only correct if the theme actually OPENS the
    // panel itself — enrove-proposal was excluded by the old prefix filter while
    // shipping only a closer, so its "On this page" panel could never open at
    // all. Silence here means the shared handler does the work.
    jQuery('.g-folio__theme-page-nav-bar-toggle')
      .not('[data-enrove-nav-toggle="own"]')
      .click(function () {
        // Class only. aria-expanded is the drawer controller's job — see below.
        jQuery('.g-folio__theme-page-mobile-nav').toggleClass('visible')
      })

    jQuery('.g-folio__theme-page-mobile-nav-back').click(function () {
      window.scrollTo({
        top: 0
      })
    })

    jQuery(window).scroll(function () {
      setNavBarBackgroundColor()
    })

    jQuery('.g-folio__theme-nav-button').click(function () {
      jQuery('.g-folio__theme-nav').addClass('visible')
    })

    jQuery('.g-folio__theme-nav-close').click(function () {
      jQuery('.g-folio__theme-nav').removeClass('visible')
    })

    jQuery('.g-folio__theme-page-nav-button').click(function () {
      jQuery('.g-folio__theme-page-nav').addClass('visible')
    })

    jQuery('.g-folio__theme-page-nav-close').click(function () {
      jQuery('.g-folio__theme-page-nav').removeClass('visible')
    })

    // ── Drawer behaviour ───────────────────────────────────────────────────
    // The handlers above are the whole of open and close: they toggle
    // `.visible` and nothing else. Everything a bare addClass cannot give you —
    // ARIA state, Escape, click-outside dismissal, scroll lock and focus
    // handling — is layered on here for any pane that opts in with
    //
    //   data-enrove-drawer="<selector of its trigger>"
    //
    // Opt-in rather than automatic because a theme that ships its own drawer
    // controller would double-handle every event. A theme that wants the shared
    // behaviour declares one attribute; a theme that owns its drawers says
    // nothing. Add data-enrove-drawer-lock="off" for a dropdown-style panel
    // that should not lock the page behind it.
    //
    // This was enrove-ebook's two missing dismissals and folio-starter's
    // private copy of the same 139 lines. See themes/README.md.
    const drawers = Array.prototype.slice
      .call(document.querySelectorAll('[data-enrove-drawer]'))
      .map(function (pane) {
        return {
          pane: pane,
          trigger: document.querySelector(pane.getAttribute('data-enrove-drawer')),
          lock: pane.getAttribute('data-enrove-drawer-lock') !== 'off',
          lastFocused: null
        }
      })

    if (drawers.length) {
      const isDrawerOpen = function (drawer) {
        return drawer.pane.classList.contains('visible')
      }

      const closeDrawer = function (drawer) {
        drawer.pane.classList.remove('visible')
      }

      const syncScrollLock = function () {
        const locked = drawers.some(function (drawer) {
          return drawer.lock && isDrawerOpen(drawer)
        })

        document.body.style.overflow = locked ? 'hidden' : ''
      }

      // A pane is visibility:hidden until it has slid in, and an element that
      // computes to hidden silently refuses focus — so wait for the transition
      // rather than guessing a delay. The timer covers a transition that never
      // fires: reduced motion, or a panel that does not animate at all.
      const focusWhenReady = function (pane, target) {
        let timer = null

        const attempt = function (event) {
          // transitionend bubbles, and the things inside a pane transition too —
          // a link tinting under the cursor would otherwise count as the pane
          // having arrived. Only the pane's own transition ends the wait.
          if (event && event.target !== pane) {
            return
          }

          pane.removeEventListener('transitionend', attempt)
          clearTimeout(timer)

          if (pane.classList.contains('visible')) {
            // A pane that is out of flow is already where the reader is looking;
            // one that is not would be scrolled to, which is not this function's
            // job — it moves focus, not the viewport.
            target.focus({ preventScroll: true })
          }
        }

        pane.addEventListener('transitionend', attempt)
        timer = setTimeout(attempt, 350)
      }

      const onDrawerToggle = function (drawer) {
        const open = isDrawerOpen(drawer)

        if (drawer.trigger) {
          drawer.trigger.setAttribute('aria-expanded', open ? 'true' : 'false')
        }

        syncScrollLock()

        if (open) {
          drawer.lastFocused = document.activeElement

          // The close button first, so Escape and Tab both start somewhere sane.
          const first = drawer.pane.querySelector(
            '.g-folio__theme-nav-close, .g-folio__theme-page-nav-close, a, button'
          )

          if (first) {
            focusWhenReady(drawer.pane, first)
          }
        } else if (drawer.lastFocused && typeof drawer.lastFocused.focus === 'function') {
          drawer.lastFocused.focus()
          drawer.lastFocused = null
        }
      }

      drawers.forEach(function (drawer) {
        new MutationObserver(function () {
          onDrawerToggle(drawer)
        }).observe(drawer.pane, { attributes: true, attributeFilter: ['class'] })
      })

      document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' && event.key !== 'Esc') {
          return
        }

        drawers.forEach(function (drawer) {
          if (isDrawerOpen(drawer)) {
            closeDrawer(drawer)
          }
        })
      })

      document.addEventListener('click', function (event) {
        drawers.forEach(function (drawer) {
          if (!isDrawerOpen(drawer)) {
            return
          }
          // The click that opened it bubbles to here too.
          if (drawer.pane.contains(event.target)) {
            return
          }
          if (drawer.trigger && drawer.trigger.contains(event.target)) {
            return
          }

          closeDrawer(drawer)
        })
      })
    }
  }

  // Breadcrumbs on enrove_folio_page editor screens are handled by
  // assets/js/enrove-gutenberg-breadcrumb.js to avoid duplicate injection.

  // ── Add New Folio Modal ──────────────────────────────────────────────────────

  const $addNewModal = jQuery('#g-add-new-modal')
  if ($addNewModal.length) {
    const addNewModalEl  = $addNewModal[0]
    const $backdrop      = $addNewModal.find('.g-add-new-modal__backdrop')

    function openAddNewModal() {
      // Always on the themes: enrove-import.js steps back from its screen.
      addNewModalEl.dispatchEvent(new CustomEvent('enrove:add-new-open'))
      addNewModalEl.removeAttribute('hidden')
      requestAnimationFrame(function () {
        addNewModalEl.classList.add('is-open')
      })
      document.body.style.overflow = 'hidden'
      $addNewModal.find('.g-add-new-modal__close').trigger('focus')
    }

    function closeAddNewModal() {
      // Held open while the picked posts are converted and the folio is made.
      if (addNewModalEl.hasAttribute('data-enrove-busy')) {
        return
      }
      addNewModalEl.classList.remove('is-open')
      document.body.style.overflow = ''
      hideAfterFade(addNewModalEl)
    }

    jQuery(document).on('click', '[data-enrove-open-add-new]', openAddNewModal)
    $addNewModal.on('click', '.g-add-new-modal__close', closeAddNewModal)
    $backdrop.on('click', closeAddNewModal)

    jQuery(document).on('keydown', function (e) {
      // An Escape another dialog has already spent (enrove-dialog.js marks
      // it with preventDefault()) is not this one's.
      if (e.key === 'Escape' && !e.isDefaultPrevented() && addNewModalEl.classList.contains('is-open')) {
        closeAddNewModal()
      }
    })

    // open_add_new is a one-shot instruction, so it is spent the moment it is
    // read. Left in the address bar it becomes the referrer for everything the
    // operator does next, and the row actions hand that referrer to core's
    // post.php, which sends them straight back to it — so trashing a folio
    // returned to ?open_add_new=1 and reopened the theme picker over the list.
    // Refreshing had the same effect.
    function consumeAddNewFlag() {
      if (!window.history || !window.history.replaceState) {
        return
      }

      const url = new URL(window.location.href)
      if (!url.searchParams.has('open_add_new')) {
        return
      }

      url.searchParams.delete('open_add_new')
      window.history.replaceState(window.history.state, '', url.toString())
    }

    // Auto-open when redirected from enrove-add-new nav link.
    if (settings.openAddNewModal) {
      openAddNewModal()
      consumeAddNewFlag()
    }

    // Intercept the sidebar "Add New Folio" nav link so it opens the modal
    // in-place when already on the All Folios page.
    jQuery('a[href*="page=enrove-add-new"]').on('click', function (e) {
      e.preventDefault()
      openAddNewModal()
    })
  }

  // A list's search on a phone: the icon opens the field in the toolbar's place,
  // and is then the way back. enrove-main.css reads aria-expanded.
  document.querySelectorAll('[data-enrove-search-toggle]').forEach(function (toggle) {
    const box = document.getElementById(toggle.getAttribute('aria-controls'))
    const field = box.querySelector('input[type="search"]')

    function setOpen(isOpen) {
      toggle.setAttribute('aria-expanded', String(isOpen))
      const target = isOpen ? field : toggle
      target.focus()
    }

    toggle.addEventListener('click', function () {
      setOpen(toggle.getAttribute('aria-expanded') !== 'true')
    })
    field.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
        event.preventDefault()
        setOpen(false)
      }
    })
  })

  // What the sample content actually seeds is a sentence too long to sit beside
  // the submit, so it hangs off an info button instead. Initialised page-wide:
  // the Add New picker and the Themes screen's details dialog both render one
  // per theme, and only the visible one is ever on screen.
  jQuery('.g-folio__sample-info').each(function () {
    createAdaptiveTooltip(this)
  })

  // Themes → Spec / Playbook: the icon-only download beside the file's name.
  jQuery('.g-docs__download').each(function () {
    createAdaptiveTooltip(this)
  })

  // Settings: the icon-only deletes on downloaded and added items.
  jQuery('.g-icon-button.g-tooltip-button').each(function () {
    createAdaptiveTooltip(this)
  })

  // ── Theme Picker Preview Overlay ────────────────────────────────────────────

  // Shared by the Add New theme picker, the folio editor's Change theme dialog
  // and the Themes screen's details dialog and WordPress theme cards — all
  // offer Preview on a theme, so all get the same overlay.
  if (Enrove.isAddNewPage() || Enrove.isFolioPage() || Enrove.isThemesPage()) {
    const previewBaseUrl = (settings.themePreviewBaseUrl || '').replace(/\?.*$/, '')
    const previewNonce   = settings.themePreviewNonce || ''

    if (previewBaseUrl && previewNonce) {

      // Build the overlay DOM once and append to body.
      const $overlay = jQuery(
        '<div id="g-tpp-overlay" class="g-tpp-overlay" role="dialog" aria-modal="true" aria-label="Theme preview" hidden>' +
          '<div class="g-tpp-header">' +
            '<div class="g-tpp-tabs" role="tablist"></div>' +
            '<button class="g-tpp-close" aria-label="Close preview">' +
              '<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">' +
                '<path d="M2 2l12 12M14 2L2 14" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>' +
              '</svg>' +
            '</button>' +
          '</div>' +
          '<div id="g-tpp-iframe-wrap" class="g-tpp-iframe-wrap">' +
            '<div class="g-tpp-loader" aria-hidden="true"><span></span><span></span><span></span></div>' +
            '<iframe id="g-tpp-iframe" class="g-tpp-iframe" src="about:blank" title="Theme preview" sandbox="allow-scripts allow-same-origin"></iframe>' +
          '</div>' +
        '</div>'
      )
      jQuery('body').append($overlay)

      const overlayEl   = $overlay[0]
      const iframeEl    = document.getElementById('g-tpp-iframe')
      const iframeWrap  = document.getElementById('g-tpp-iframe-wrap')
      let   currentThemeId = null
      let   opener = null

      // A folio theme shows its cover and two pages, a WordPress theme the two
      // starters. The microsite's own menu leads to its other pages.
      const folioThemeTabs = [
        { view: 'cover', page: 0, label: wp.i18n.__('Cover', 'enrove-folios') },
        { view: 'page', page: 0, label: wp.i18n.__('Page 1', 'enrove-folios') },
        { view: 'page', page: 1, label: wp.i18n.__('Page 2', 'enrove-folios') }
      ]
      const wordPressThemeTabs = [
        { view: 'landing', page: 0, label: wp.i18n.__('Landing page', 'enrove-folios') },
        { view: 'microsite', page: 0, label: wp.i18n.__('Microsite', 'enrove-folios') }
      ]

      function showTabs(tabs, active) {
        const list = $overlay.find('.g-tpp-tabs').empty()
        tabs.forEach(function (tab) {
          jQuery('<button type="button" class="g-tpp-tab" role="tab"></button>')
            .attr({ 'data-view': tab.view, 'data-page-index': tab.page, 'aria-selected': String(tab === active) })
            .toggleClass('is-active', tab === active)
            .text(tab.label)
            .appendTo(list)
        })
      }

      function buildPreviewUrl(themeId, view, pageIndex) {
        return previewBaseUrl +
          '?enrove_theme_preview=' + encodeURIComponent(themeId) +
          '&enrove_preview_view='  + encodeURIComponent(view) +
          '&enrove_preview_page='  + encodeURIComponent(pageIndex) +
          '&_wpnonce='             + encodeURIComponent(previewNonce)
      }

      function setActiveTab(tabEl) {
        $overlay.find('.g-tpp-tab')
          .removeClass('is-active')
          .attr('aria-selected', 'false')
        jQuery(tabEl)
          .addClass('is-active')
          .attr('aria-selected', 'true')
      }

      function loadIframe(view, pageIndex) {
        const url = buildPreviewUrl(currentThemeId, view, pageIndex)
        iframeWrap.classList.add('is-loading')
        iframeEl.src = url
        iframeEl.addEventListener('load', function handler() {
          iframeEl.removeEventListener('load', handler)
          iframeWrap.classList.remove('is-loading')
        }, { once: true })
      }

      // Open overlay when a Preview button is clicked.
      jQuery(document).on('click', '.g-theme-preview-btn, [data-theme-preview]', function (e) {
        e.stopPropagation()
        currentThemeId = String(jQuery(this).data('theme-id') || '')
        if (!currentThemeId) return

        // A menu has closed by now, and its button has the focus.
        opener = this.offsetParent ? this : document.activeElement

        // The first tab, or the starter chosen in the Add New dialog.
        const tabs = isWordPressTheme(currentThemeId) ? wordPressThemeTabs : folioThemeTabs
        const starter = jQuery(this).closest('form').find('input[name="starter"]:checked').val()
        const firstTab = tabs.find(function (tab) { return tab.view === starter }) || tabs[0]
        showTabs(tabs, firstTab)

        // Show overlay (remove hidden attr so CSS transition fires).
        overlayEl.removeAttribute('hidden')
        requestAnimationFrame(function () {
          overlayEl.classList.add('is-open')
        })
        document.body.style.overflow = 'hidden'

        loadIframe(firstTab.view, firstTab.page)
        $overlay.find('.g-tpp-close').trigger('focus')
      })

      // Not a view transition: WordPress names its admin menu's items for its own,
      // and they would be drawn over the overlay.
      $overlay.on('click', '.g-tpp-tab', function () {
        if (this.classList.contains('is-active')) return
        const view      = String(jQuery(this).data('view') || 'cover')
        const pageIndex = parseInt(jQuery(this).data('page-index') || 0, 10)

        setActiveTab(this)
        loadIframe(view, pageIndex)
      })

      // Close helpers.
      function closeOverlay() {
        overlayEl.classList.remove('is-open')
        document.body.style.overflow = ''
        if (opener) opener.focus({ preventScroll: true })
        opener = null
        overlayEl.addEventListener('transitionend', function handler() {
          overlayEl.removeEventListener('transitionend', handler)
          overlayEl.setAttribute('hidden', '')
          iframeEl.src = 'about:blank'
          iframeWrap.classList.remove('is-loading')
        }, { once: true })
      }

      $overlay.on('click', '.g-tpp-close', closeOverlay)

      // Close on backdrop click.
      $overlay.on('click', function (e) {
        if (e.target === overlayEl) closeOverlay()
      })

      // Escape key.
      jQuery(document).on('keydown', function (e) {
        if (e.key === 'Escape' && overlayEl.classList.contains('is-open')) {
          closeOverlay()
        }
      })
    }
  }

  // Default folio title placeholder (Settings → General). Keep the placeholder
  // honest: it previews the title a folio would get from the currently
  // selected default theme, so an empty field is not a mystery. Purely
  // cosmetic — the value is resolved server side on create.
  ;(function () {
    const themes = document.getElementById('enrove-default-theme-id')
    const title = document.getElementById('enrove-default-folio-title')
    if (!themes || !title) {
      return
    }
    themes.addEventListener('change', function () {
      const option = themes.options[themes.selectedIndex]
      title.placeholder = (option && option.getAttribute('data-default-title')) || title.placeholder
    })
  })()
})
