/*!
 * MSP interface helpers (Phase 7B). Plain JavaScript, no build step, loaded with `defer` by the shared layouts.
 *
 * 1. Navigation progress: a slim top bar for ordinary same-tab HTML navigation, shown only when the next page
 *    is slow to arrive (delay), indeterminate (no invented percentage). Modified clicks, new tabs, in-page
 *    anchors, downloads, exports, print, toggles and links with data-msp-no-progress are left alone.
 * 2. Form submission feedback: after a valid submission that was not cancelled (confirm dialogs, other
 *    handlers), the activated button shows a contextual pending label ("Submitting for approval…"). The button
 *    is NOT disabled, so its name/value are still submitted; further submissions of the same form are refused
 *    on the client while it is pending (the server keeps its own idempotency and maker/checker checks).
 *    Nothing ever says "Posted" or "Approved": only the server's next page does. A POST is never replayed;
 *    when the server is slow, the user is told how to check the operation before acting again.
 * 3. Wide tables become keyboard-scrollable regions; tables marked .msp-stack are shown as labelled rows on
 *    small screens (no column is hidden).
 *
 * All states are cleared on back/forward restoration (pageshow) and the bar never blocks the page.
 * Respects prefers-reduced-motion through CSS. Strings come from <html data-msp-i18n="{…}"> (translatable).
 */
(function () {
  'use strict'
  if (window.MSP && window.MSP.loaded) return // shared widgets initialise once per document
  const root = document.documentElement
  let i18n = {}
  try { i18n = JSON.parse(root.getAttribute('data-msp-i18n') || '{}') } catch (e) { i18n = {} }
  const t = (key, fallback) => i18n[key] || fallback
  const english = (root.getAttribute('lang') || 'en').toLowerCase().startsWith('en')

  const SHOW_DELAY = 150 // ms before the bar appears; fast pages never flash it
  const SAFETY_HIDE = 20000 // a navigation that has not unloaded by then was cancelled or became a download
  const SLOW_NOTICE = 15000 // a POST still waiting by then gets the "do not repeat" guidance

  // ---------------------------------------------------------------- live region (one announcement per change)
  let live = null
  function announce (message) {
    if (!live) {
      live = document.getElementById('msp-live')
      if (!live) {
        live = document.createElement('div')
        live.id = 'msp-live'
        live.className = 'visually-hidden'
        live.setAttribute('role', 'status')
        live.setAttribute('aria-live', 'polite')
        document.body.appendChild(live)
      }
    }
    if (live.textContent === message) return
    live.textContent = message
  }

  // ---------------------------------------------------------------- progress bar
  let bar = null
  let showTimer = 0
  let hideTimer = 0
  function progressElement () {
    if (bar) return bar
    bar = document.createElement('div')
    bar.className = 'msp-progress'
    bar.setAttribute('aria-hidden', 'true') // decorative; status text goes through the live region
    document.body.appendChild(bar)
    return bar
  }
  function startProgress () {
    clearTimeout(showTimer)
    clearTimeout(hideTimer)
    showTimer = setTimeout(() => {
      progressElement().classList.add('is-active')
      root.setAttribute('aria-busy', 'true')
    }, SHOW_DELAY)
    hideTimer = setTimeout(stopProgress, SAFETY_HIDE)
  }
  function stopProgress () {
    clearTimeout(showTimer)
    clearTimeout(hideTimer)
    if (bar) bar.classList.remove('is-active')
    root.removeAttribute('aria-busy')
  }

  const DOWNLOADISH = /(^|[\/._-])(export|exports|download|downloads|print|csv|xlsx?|pdf)([\/._?-]|$)/i
  function leavesPage (url) {
    return !(url.pathname === location.pathname && url.search === location.search && url.hash !== '')
  }
  function ordinaryLink (event, a) {
    if (event.defaultPrevented || event.button !== 0) return false
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return false
    if (a.hasAttribute('download') || a.hasAttribute('data-msp-no-progress') || a.hasAttribute('data-bs-toggle')) return false
    const target = (a.getAttribute('target') || '').toLowerCase()
    if (target && target !== '_self') return false
    const href = a.getAttribute('href')
    if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel|data|blob):/i.test(href)) return false
    let url
    try { url = new URL(a.href, location.href) } catch (e) { return false }
    if (url.origin !== location.origin) return false
    if (DOWNLOADISH.test(url.pathname) || /(^|&)(export|format|download)=/i.test(url.search.slice(1))) return false
    return leavesPage(url)
  }
  document.addEventListener('click', (event) => {
    const a = event.target.closest && event.target.closest('a[href]')
    if (a && ordinaryLink(event, a)) startProgress()
  })

  // ---------------------------------------------------------------- pending labels for form submissions
  const DOUBLE = { submit: 'submitting', cancel: 'cancelling', commit: 'committing', admit: 'admitting', omit: 'omitting',
    permit: 'permitting', log: 'logging', set: 'setting', reset: 'resetting', run: 'running', stop: 'stopping', plan: 'planning',
    upload: 'uploading', see: 'seeing', free: 'freeing', agree: 'agreeing' }
  function gerund (word) {
    const w = word.toLowerCase()
    if (DOUBLE[w]) return DOUBLE[w]
    if (w.endsWith('ie')) return w.slice(0, -2) + 'ying'
    if (w.endsWith('e') && !w.endsWith('ee')) return w.slice(0, -1) + 'ing'
    return w + 'ing'
  }
  function pendingLabel (form, button) {
    const explicit = (button && button.getAttribute('data-pending-label')) || form.getAttribute('data-pending-label')
    if (explicit) return explicit
    const text = button ? (button.tagName === 'INPUT' ? button.value : button.textContent).replace(/\s+/g, ' ').trim() : ''
    if (english && /^[A-Za-z]+( .*)?$/.test(text) && text.length <= 60) {
      const [first, ...rest] = text.split(' ')
      const g = gerund(first)
      return g.charAt(0).toUpperCase() + g.slice(1) + (rest.length ? ' ' + rest.join(' ') : '') + '…'
    }
    return t('working', 'Working…')
  }
  function skipForm (form, submitter) {
    if (form.hasAttribute('data-msp-no-pending')) return true
    const target = ((submitter && submitter.getAttribute('formtarget')) || form.getAttribute('target') || '').toLowerCase()
    if (target && target !== '_self') return true
    const action = (submitter && submitter.getAttribute('formaction')) || form.getAttribute('action') || location.href
    let url
    try { url = new URL(action, location.href) } catch (e) { return true }
    if (submitter && (submitter.hasAttribute('data-msp-no-pending') || /export|download|print|format/i.test(submitter.getAttribute('name') || '') ||
      /^(csv|xlsx?|pdf|print)$/i.test(submitter.getAttribute('value') || ''))) return true
    return DOWNLOADISH.test(url.pathname) || /(^|&)(export|format|download)=/i.test(url.search.slice(1))
  }

  function markPending (form, button) {
    const label = pendingLabel(form, button)
    form.setAttribute('data-msp-submitting', '1')
    form.setAttribute('aria-busy', 'true')
    if (button) {
      // Keep the control focusable and submitted (not disabled); reserve its width so nothing jumps.
      button.style.minWidth = button.getBoundingClientRect().width + 'px'
      button.setAttribute('data-msp-original', button.tagName === 'INPUT' ? button.value : button.innerHTML)
      button.setAttribute('aria-disabled', 'true')
      button.classList.add('msp-pending')
      if (button.tagName === 'INPUT') {
        // An input's value is what it submits: relabel it only when it has no name.
        if (!button.name) button.value = label
      } else {
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-2 msp-spinner" aria-hidden="true"></span>'
        button.appendChild(document.createTextNode(label))
      }
    }
    announce(label)
    if ((form.getAttribute('method') || 'get').toLowerCase() === 'post') {
      const timer = setTimeout(() => slowNotice(form, button), SLOW_NOTICE)
      form.setAttribute('data-msp-slow-timer', String(timer))
    }
  }

  function slowNotice (form, button) {
    if (!form.isConnected || form.getAttribute('data-msp-submitting') !== '1' || form.querySelector('.msp-slow')) return
    const note = document.createElement('div')
    note.className = 'msp-slow alert alert-warning mt-2 mb-0 py-2 small'
    note.setAttribute('role', 'status')
    const check = form.getAttribute('data-msp-check-url')
    const reference = form.getAttribute('data-msp-reference')
    note.textContent = t('slow', 'Still waiting for the server. Do not submit again: the first request may still complete. If this page does not update, ' +
      'open the record or its register and check its status before trying another action.') + (reference ? ' ' + t('reference', 'Reference') + ': ' + reference + '.' : '')
    if (check) {
      const link = document.createElement('a')
      link.href = check
      link.className = 'ms-1'
      link.textContent = t('check', 'Check status')
      link.setAttribute('data-msp-no-progress', '')
      note.appendChild(link)
    }
    ;(button && button.parentElement ? button.parentElement : form).appendChild(note)
    announce(note.textContent)
  }

  function clearPending (form) {
    form.removeAttribute('data-msp-submitting')
    form.removeAttribute('aria-busy')
    clearTimeout(Number(form.getAttribute('data-msp-slow-timer')))
    form.removeAttribute('data-msp-slow-timer')
    form.querySelectorAll('.msp-slow').forEach((n) => n.remove())
    form.querySelectorAll('.msp-pending').forEach(restoreButton)
    if (form.id) document.querySelectorAll('.msp-pending[form="' + CSS.escape(form.id) + '"]').forEach(restoreButton)
  }
  function restoreButton (button) {
    const original = button.getAttribute('data-msp-original')
    if (original !== null) {
      if (button.tagName === 'INPUT') button.value = original
      else button.innerHTML = original
    }
    button.removeAttribute('data-msp-original')
    button.removeAttribute('aria-disabled')
    button.classList.remove('msp-pending')
    button.style.minWidth = ''
  }

  // Capture phase: refuse a second submission of a form that is already pending, before any other handler.
  document.addEventListener('submit', (event) => {
    if (event.target.getAttribute && event.target.getAttribute('data-msp-submitting') === '1') {
      event.preventDefault()
      event.stopImmediatePropagation()
      announce(t('already', 'Already submitted. Waiting for the server.'))
    }
  }, true)
  // Bubble phase: runs after inline onsubmit/confirm handlers; a cancelled submission stays untouched.
  document.addEventListener('submit', (event) => {
    const form = event.target
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return
    const submitter = event.submitter || null
    if (skipForm(form, submitter)) return
    markPending(form, submitter && submitter.matches('button, input[type=submit], input[type=image]') ? submitter : null)
    startProgress()
  })
  // A button that is pending must not be pressed again (keyboard or pointer); its form refuses anyway.
  document.addEventListener('click', (event) => {
    const pending = event.target.closest && event.target.closest('.msp-pending')
    if (pending) { event.preventDefault(); event.stopPropagation() }
  }, true)

  // ---------------------------------------------------------------- reset on back/forward restoration and cancel
  function resetAll () {
    stopProgress()
    document.querySelectorAll('form[data-msp-submitting]').forEach(clearPending)
    document.querySelectorAll('.msp-pending').forEach(restoreButton)
  }
  window.addEventListener('pageshow', (event) => { if (event.persisted) resetAll() })
  // Esc stops loading in most browsers; there is no event for it, so treat it as a cancel of the visual state.
  document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && bar && bar.classList.contains('is-active')) resetAll() })

  // ---------------------------------------------------------------- tables
  function enhanceTables (scope) {
    scope.querySelectorAll('.table-responsive').forEach((wrap) => {
      if (wrap.hasAttribute('data-msp-table')) return
      wrap.setAttribute('data-msp-table', '')
      const table = wrap.querySelector('table')
      if (!table) return
      const title = wrap.closest('.card') && wrap.closest('.card').querySelector('.card-title')
      const sync = () => {
        const scrolls = wrap.scrollWidth > wrap.clientWidth + 1
        wrap.classList.toggle('msp-scrolls', scrolls)
        if (scrolls) {
          wrap.setAttribute('tabindex', '0') // keyboard users can scroll the hidden columns into view
          wrap.setAttribute('role', 'region')
          wrap.setAttribute('aria-label', (title ? title.textContent.trim() + ': ' : '') + t('scroll', 'table, scroll horizontally for more columns'))
        } else if (wrap.getAttribute('tabindex') === '0') {
          wrap.removeAttribute('tabindex'); wrap.removeAttribute('role'); wrap.removeAttribute('aria-label')
        }
      }
      sync()
      if (window.ResizeObserver) new ResizeObserver(sync).observe(wrap)
    })
    scope.querySelectorAll('table.msp-stack:not(.msp-labelled)').forEach((table) => {
      const heads = Array.from(table.querySelectorAll('thead th')).map((th) => th.textContent.replace(/\s+/g, ' ').trim())
      table.querySelectorAll('tbody tr').forEach((tr) => {
        let col = 0
        Array.from(tr.children).forEach((cell) => {
          if (!cell.hasAttribute('data-label') && heads[col]) cell.setAttribute('data-label', heads[col])
          col += Number(cell.getAttribute('colspan') || 1)
        })
      })
      table.classList.add('msp-labelled')
    })
  }

  function init () {
    enhanceTables(document)
    // Server-side validation errors: move focus to the first invalid field once, so keyboard users land on it.
    const invalid = document.querySelector('form .is-invalid:not([type=hidden])')
    if (invalid && !document.querySelector('[autofocus]') && typeof invalid.focus === 'function') {
      invalid.focus({ preventScroll: false })
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true })
  else init()

  window.MSP = { loaded: true, startProgress, stopProgress, announce, enhanceTables, resetAll }
})()
