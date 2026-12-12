// Phase 7B: browser acceptance for loading feedback, submit states and shared widgets.
//
//   node tools/v1/ui/acceptance.mjs <base-url> <output-file.json>
//
// Runs against a local server on the disposable staging database built by tests/Feature/V1/UiStagingDatasetTest.php
// (msp_ui_staging_test). Financial rows are counted directly in that database with the mysql client, so every
// "one instruction per submission" check compares real row counts before and after. Never point this at a
// database holding customer data: it creates refund requests and decides them.
import { createRequire } from 'node:module'
import { execFileSync } from 'node:child_process'
import fs from 'node:fs'
const { chromium } = createRequire(import.meta.url)('playwright')

const [base = 'http://127.0.0.1:8077', outFile = 'storage/app/private/v1-ui/acceptance.json'] = process.argv.slice(2)
const DB = process.env.V1_UI_DB || 'msp_ui_staging_test'
if (!/_test$/.test(DB)) throw new Error('Refusing to run against a database whose name does not end in _test')
const PASSWORD = 'not-a-real-password' // fixture password of the disposable staging users

const sql = (q) => execFileSync('mysql', ['-N', '-B', DB, '-e', q]).toString().trim()
const count = (table, where = '1=1') => Number(sql(`select count(*) from ${table} where ${where}`))
const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

const results = []
const check = (name, ok, detail = {}) => {
  results.push({ name, ok: !!ok, detail })
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}  ${JSON.stringify(detail)}`)
}

// Records, from inside the page, when the progress bar became active and what the activated control showed.
// Console messages survive the navigation that replaces the page, unlike page.evaluate.
const observer = () => {
  const t0 = performance.now()
  const log = (kind, data) => console.log('MSPOBS ' + JSON.stringify({ kind, t: Math.round(performance.now() - t0), ...data }))
  window.__mspClickAt = null
  document.addEventListener('click', () => { window.__mspClickAt = performance.now() }, true)
  document.addEventListener('submit', () => { window.__mspClickAt = window.__mspClickAt || performance.now() }, true)
  const watch = () => {
    new MutationObserver((list) => {
      for (const m of list) {
        const el = m.target
        if (el.classList && el.classList.contains('msp-progress') && el.classList.contains('is-active')) {
          log('bar', { sinceAction: window.__mspClickAt ? Math.round(performance.now() - window.__mspClickAt) : null, valuenow: el.getAttribute('aria-valuenow'), text: el.textContent })
        }
        if (el.classList && el.classList.contains('msp-pending')) {
          log('pending', { label: el.textContent.trim(), disabled: !!el.disabled, ariaDisabled: el.getAttribute('aria-disabled'), name: el.getAttribute('name'), value: el.getAttribute('value') })
          setTimeout(() => log('pending-later', { focus: document.activeElement && (document.activeElement.id || document.activeElement.tagName), live: (document.getElementById('msp-live') || {}).textContent || '' }), 120)
        }
      }
    }).observe(document.documentElement, { subtree: true, attributes: true, attributeFilter: ['class'] })
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch); else watch()
}

const browser = await chromium.launch()

// The login route is rate limited, so each user signs in once and later contexts reuse the session cookie.
const signedIn = {}
async function storageFor (user) {
  if (signedIn[user]) return signedIn[user]
  const context = await browser.newContext()
  const page = await context.newPage()
  // POST /login is limited to 5 sign-ins a minute per IP (throttle:5,1). Every persona signs in from
  // 127.0.0.1, so wait out the limiter and try again instead of failing the run.
  let response
  for (let attempt = 0; attempt < 4; attempt++) {
    await page.goto(base + '/login')
    await page.fill('input[name=email]', `${user}@example.test`)
    await page.fill('input[name=password]', PASSWORD)
    ;[response] = await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')])
    if (!response || response.status() !== 429) break
    const wait = Number(response.headers()['retry-after'] || 60)
    await new Promise((resolve) => setTimeout(resolve, (wait + 1) * 1000))
  }
  if (/\/login/.test(page.url())) {
    const shown = (await page.locator('.invalid-feedback, .alert').allInnerTexts()).join(' | ')
    throw new Error(`Sign-in failed for ${user}: HTTP ${response && response.status()} ${shown}`)
  }
  signedIn[user] = await context.storageState()
  await context.close()
  return signedIn[user]
}

async function session (user, options = {}) {
  const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, ...options, storageState: await storageFor(user) })
  const page = await context.newPage()
  const events = []
  const errors = []
  page.on('console', (m) => {
    const text = m.text()
    if (text.startsWith('MSPOBS ')) events.push(JSON.parse(text.slice(7)))
    else if (m.type() === 'error') errors.push(text)
  })
  page.on('pageerror', (e) => errors.push(String(e.message || e)))
  if (options.javaScriptEnabled !== false) await page.addInitScript(observer)
  return { context, page, events, errors }
}

// Delays matching requests on their way to the server (a throttled connection for that route only).
async function delay (page, matcher, ms) {
  await page.route(matcher, async (route) => { await sleep(ms); await route.continue().catch(() => {}) })
}

const barShown = (events) => events.filter((e) => e.kind === 'bar')
const pendings = (events) => events.filter((e) => e.kind === 'pending')

try {
  // ---------------------------------------------------------------- navigation: fast, throttled, modified, download
  {
    const { context, page, events, errors } = await session('owner-P5')
    await page.goto(base + '/dashboard')

    // Fast: the bar is delayed, so an answer inside the delay never shows it.
    events.length = 0
    await page.route('**/savings/accounts', (route) => route.continue())
    const fastStart = Date.now()
    await Promise.all([page.waitForURL('**/savings/accounts'), page.click('a[href$="/savings/accounts"]')])
    const fastMs = Date.now() - fastStart
    const fastBars = barShown(events)
    check('fast navigation: bar only if the answer took longer than the 150 ms delay', fastMs >= 150 || fastBars.length === 0, { navigationMs: fastMs, barEvents: fastBars })

    // Throttled: the bar appears after the delay, without an invented percentage.
    events.length = 0
    await delay(page, (u) => u.pathname === '/dashboard', 1500)
    await page.goto(base + '/savings/accounts')
    events.length = 0
    await Promise.all([page.waitForURL('**/dashboard'), page.click('.navbar-vertical a[href$="/dashboard"]')])
    const slow = barShown(events)[0]
    check('throttled navigation: bar shown after its delay, no percentage', slow && slow.sinceAction >= 140 && slow.sinceAction < 1400 && !slow.valuenow && !slow.text, { bar: slow || null })
    await page.unroute((u) => u.pathname === '/dashboard')

    // Download/export link: left to the browser, no bar.
    events.length = 0
    const exportLink = page.locator('a[href*="/dashboard/export"]').first()
    const [download] = await Promise.all([page.waitForEvent('download', { timeout: 15000 }), exportLink.click()])
    await sleep(400)
    check('export download: browser download, no bar, page unchanged', download && barShown(events).length === 0 && page.url().endsWith('/dashboard'),
      { suggested: download ? download.suggestedFilename() : null, barEvents: barShown(events).length })

    // Modified click (Ctrl/Cmd): opens a new tab; the current page shows nothing.
    events.length = 0
    const [popup] = await Promise.all([context.waitForEvent('page'), page.click('.navbar-vertical a[href$="/savings/accounts"]', { modifiers: ['ControlOrMeta'] })])
    await sleep(400)
    check('modified click: new tab, no bar on the current page', popup && barShown(events).length === 0 && page.url().endsWith('/dashboard'), { newTab: popup ? popup.url().replace(base, '') : null })
    if (popup) await popup.close()

    // Back/forward: the restored page has no active bar or busy state.
    await Promise.all([page.waitForURL('**/savings/accounts'), page.click('.navbar-vertical a[href$="/savings/accounts"]')])
    await page.goBack()
    await sleep(300)
    const backState = await page.evaluate(() => ({ bar: !!document.querySelector('.msp-progress.is-active'), busy: document.documentElement.getAttribute('aria-busy'), pending: document.querySelectorAll('.msp-pending').length, type: performance.getEntriesByType('navigation')[0]?.type }))
    await page.goForward()
    await sleep(300)
    const fwdState = await page.evaluate(() => ({ bar: !!document.querySelector('.msp-progress.is-active'), busy: document.documentElement.getAttribute('aria-busy') }))
    check('back/forward: no stale bar or busy state', !backState.bar && !backState.busy && !backState.pending && !fwdState.bar && !fwdState.busy, { backState, fwdState })

    // Escape stops the bar on a slow navigation; the navigation itself continues natively.
    check('no JavaScript errors during navigation checks', errors.length === 0, { errors })
    await context.close()
  }

  // ---------------------------------------------------------------- offline
  {
    const { context, page, events } = await session('p5-cashier')
    await page.goto(base + '/savings/deposits/create?account_id=1')
    const before = count('savings_transactions')
    await page.fill('input[name=amount]', '1000.0000')
    await context.setOffline(true)
    events.length = 0
    await page.click('.card-footer button.btn-primary', { noWaitAfter: true }).catch(() => {})
    await sleep(1500)
    const offlineUrl = page.url()
    await context.setOffline(false)
    if (offlineUrl.startsWith('chrome-error')) await page.goBack().catch(() => {})
    await sleep(500)
    const restored = await page.evaluate(() => ({ url: location.pathname, pending: document.querySelectorAll('.msp-pending').length, submitting: document.querySelectorAll('[data-msp-submitting]').length, bar: !!document.querySelector('.msp-progress.is-active') })).catch((e) => ({ error: String(e) }))
    check('offline submit: no row created, page usable again after reconnecting', count('savings_transactions') === before && !restored.pending && !restored.submitting && !restored.bar,
      { offlineUrl: offlineUrl.replace(base, ''), restored, pendingShown: pendings(events).map((e) => e.label) })
    // Back online, a deliberate new submission creates exactly one instruction (used by the approval check below).
    await page.goto(base + '/savings/deposits/create?account_id=1')
    await page.fill('input[name=amount]', '1000.0000')
    await Promise.all([page.waitForURL(/savings\/transactions\/\d+/), page.click('.card-footer button.btn-primary')])
    check('online submit after reconnecting: exactly one deposit instruction', count('savings_transactions') === before + 1, { added: count('savings_transactions') - before })
    await context.close()
  }

  // ---------------------------------------------------------------- invalid form, repeated submit, keyboard, confirm-cancel, approval
  let refundId = null
  {
    const { context, page, events } = await session('p5-acc')
    await page.goto(base + '/payments/refunds/create')
    const payment = await page.$eval('#payment_transaction_id option:nth-child(2)', (o) => o.value)
    const before = count('pay_refunds')

    // Server-side validation failure: focus on the first invalid field, described by its error, busy cleared.
    await page.selectOption('#payment_transaction_id', payment)
    await page.fill('#amount', '12.123456')
    await page.fill('#reason', 'Customer charged twice for one invoice (staging check).')
    await Promise.all([page.waitForNavigation(), page.click('.card-footer button.btn-primary')])
    await sleep(200)
    const invalid = await page.evaluate(() => ({ focus: document.activeElement?.id, ariaInvalid: document.getElementById('amount').getAttribute('aria-invalid'), describedBy: document.getElementById('amount').getAttribute('aria-describedby'), error: document.getElementById('amount-error')?.textContent.trim(), pending: document.querySelectorAll('.msp-pending').length, kept: document.getElementById('reason').value.length > 0 }))
    check('invalid form: focus on first invalid field, error linked, input kept, busy cleared', invalid.focus === 'amount' && invalid.ariaInvalid === 'true' && /amount-error/.test(invalid.describedBy || '') && !invalid.pending && invalid.kept && count('pay_refunds') === before, invalid)

    // Keyboard only + repeated submit on a slow server: Enter submits; repeated Enter/clicks send nothing more.
    await page.fill('#amount', '1.0000')
    let posts = 0
    await page.route((u) => u.pathname === '/payments/refunds', async (route) => { if (route.request().method() === 'POST') { posts++; await sleep(2500) } await route.continue().catch(() => {}) })
    events.length = 0
    await page.focus('#amount')
    await page.keyboard.press('Enter')
    await sleep(400)
    // page.evaluate cannot run while the navigation is pending, so the in-page observer reports the state.
    const p0 = pendings(events)[0]
    const later = events.find((e) => e.kind === 'pending-later')
    const mid = p0 ? { label: p0.label, ariaDisabled: p0.ariaDisabled, disabled: p0.disabled, focus: later?.focus, live: later?.live } : null
    await page.keyboard.press('Enter').catch(() => {})
    await page.click('.card-footer button.btn-primary', { noWaitAfter: true, timeout: 1000 }).catch(() => {})
    await page.waitForURL(/\/payments\/refunds\/\d+$/, { timeout: 20000 })
    refundId = Number(page.url().match(/(\d+)$/)[1])
    const after = count('pay_refunds')
    check('keyboard submit: pending label on the control, focus kept, announced', mid && /Submitting refund for approval/.test(mid.label) && mid.ariaDisabled === 'true' && !mid.disabled && mid.focus === 'amount' && /Submitting/.test(mid.live || ''), mid)
    check('repeated submit while pending: one POST, one refund row', posts === 1 && after === before + 1, { posts, rowsAdded: after - before })
    const shown = await page.textContent('body')
    check('confirmation only after the server answered', /Refund request submitted for approval/.test(shown) && !/Approved/.test(mid?.label || ''), { refundId })
    await context.close()
  }
  {
    const { context, page, events } = await session('owner-P5')
    await page.goto(base + `/payments/refunds/${refundId}`)
    const approveBtn = page.locator('button.btn-success', { hasText: 'Approve' })
    const hasApprove = await approveBtn.count()
    if (!hasApprove) {
      check('refund approval available to an independent approver', false, { refundId, note: 'the owner has no Approve button' })
    } else {
      // Cancelling the confirmation leaves the control untouched and sends nothing.
      page.once('dialog', (d) => d.dismiss())
      events.length = 0
      await approveBtn.click()
      await sleep(300)
      const cancelled = await approveBtn.evaluate((b) => ({ pending: b.classList.contains('msp-pending'), label: b.textContent.trim() }))
      check('confirm cancelled: control untouched, nothing sent', !cancelled.pending && cancelled.label === 'Approve' && pendings(events).length === 0 && sql(`select status from pay_refunds where id=${refundId}`) === 'pending', cancelled)

      page.once('dialog', (d) => d.accept())
      events.length = 0
      await Promise.all([page.waitForNavigation(), approveBtn.click()])
      const pend = pendings(events)[0]
      const status = sql(`select status from pay_refunds where id=${refundId}`)
      check('approval: pending label (never "Approved") until the server answers, then one decision', pend && /Approving/.test(pend.label) && !/Approved/.test(pend.label) && pend.name === null && status === 'approved' && /Refund decision recorded/.test(await page.textContent('body')),
        { pending: pend || null, status })
    }
    await context.close()
  }
  {
    const { context, page, events } = await session('p5-manager')
    // A savings deposit instruction approved by the checker: the submitted name/value pair reaches the server.
    const pendingTx = sql("select id from savings_transactions where status='pending' and transaction_type='deposit' order by id limit 1")
    if (!pendingTx) check('savings approval: a pending deposit instruction exists to approve', false)
    if (pendingTx) {
      await page.goto(base + `/savings/transactions/${pendingTx}`)
      const btn = page.locator('form[action$="/approve"] button[type=submit], form[action$="/approve"] button:not([type])').first()
      if (await btn.count()) {
        page.once('dialog', (d) => d.accept())
        events.length = 0
        const [req] = await Promise.all([page.waitForRequest((r) => r.method() === 'POST' && r.url().endsWith('/approve')), btn.click()])
        await page.waitForLoadState('load')
        const st = sql(`select status from savings_transactions where id=${pendingTx}`)
        const pend = pendings(events)[0]
        check('savings approval: one POST, pending label then server status', pend && !/Approved|Posted/.test(pend.label) && ['approved', 'posted'].includes(st), { pending: pend || null, status: st, posted: (req.postData() || '').replace(/_token=[^&]+/, '_token=…') })
      } else check('savings approval control present for the manager', false, { pendingTx })
    }
    await context.close()
  }

  // ---------------------------------------------------------------- reduced motion
  {
    const { context, page } = await session('owner-P5', { reducedMotion: 'reduce' })
    await page.goto(base + '/dashboard')
    const anim = await page.evaluate(() => { window.MSP.startProgress(); return new Promise((r) => setTimeout(() => { const el = document.querySelector('.msp-progress'); r({ active: el.classList.contains('is-active'), animation: getComputedStyle(el, '::before').animationName }); window.MSP.stopProgress() }, 300)) })
    check('reduced motion: progress bar static', anim.active && anim.animation === 'none', anim)
    await context.close()
  }

  // ---------------------------------------------------------------- mobile width
  {
    const { context, page, errors } = await session('owner-P5', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true })
    for (const path of ['/payments/reconciliations/1', '/accounting/bank-reconciliations/1', '/savings/accounts/1', '/loans/accounts/1']) {
      await page.goto(base + path)
      const m = await page.evaluate(() => {
        const stacked = [...document.querySelectorAll('table.msp-stack.msp-labelled')]
        const cells = stacked.flatMap((t) => [...t.querySelectorAll('tbody td[data-label]')])
        const hiddenCells = cells.filter((td) => td.offsetParent === null || td.getBoundingClientRect().right > window.innerWidth + 1)
        return { docOverflow: document.documentElement.scrollWidth - window.innerWidth, stacked: stacked.length, labelled: cells.length, offscreen: hiddenCells.length, label: cells[0] ? getComputedStyle(cells[0], '::before').content : null }
      })
      check(`mobile 390px ${path}: every column stays visible with its label, no page overflow`, m.docOverflow <= 1 && m.stacked > 0 && m.offscreen === 0, m)
    }
    check('mobile: no JavaScript errors', errors.length === 0, { errors })
    await context.close()
  }

  // ---------------------------------------------------------------- shared widgets, once, including after history navigation
  {
    const { context, page, errors } = await session('owner-P5')
    const widgets = async () => page.evaluate(() => ({
      progress: document.querySelectorAll('.msp-progress').length,
      live: document.querySelectorAll('#msp-live').length,
      tomSelect: document.querySelectorAll('.ts-wrapper').length,
      tomSelectSources: document.querySelectorAll('select.tomselected').length,
      loaded: !!(window.MSP && window.MSP.loaded),
    }))
    await page.goto(base + '/clients/create')
    const first = await widgets()
    await page.goto(base + '/dashboard')
    await page.goBack()
    await sleep(300)
    const again = await widgets()
    check('Tom Select enhances each select once, also after back navigation', first.tomSelect > 0 && first.tomSelect === first.tomSelectSources && again.tomSelect === again.tomSelectSources && again.live <= 1 && again.progress <= 1, { first, again })

    await page.goto(base + '/dashboard')
    const theme0 = await page.evaluate(() => document.documentElement.getAttribute('data-bs-theme') || document.body.getAttribute('data-bs-theme'))
    const toggle = page.locator('[data-msp-theme-toggle]').filter({ visible: true }).first()
    await toggle.click()
    await sleep(300)
    const theme1 = await page.evaluate(() => document.documentElement.getAttribute('data-bs-theme') || document.body.getAttribute('data-bs-theme'))
    await page.click('.msp-settings-trigger')
    await sleep(500)
    const offcanvas = await page.evaluate(() => document.getElementById('offcanvas-settings')?.classList.contains('show'))
    await page.keyboard.press('Escape')
    await sleep(400)
    await page.click('[aria-label="Show notifications"]')
    await sleep(300)
    const notifications = await page.evaluate(() => document.querySelectorAll('.dropdown-menu.show').length)
    check('theme toggle, theme settings panel and notifications each respond once', theme0 !== theme1 && offcanvas && notifications === 1, { theme0, theme1, offcanvas, notifications })
    await page.keyboard.press('Escape')
    await toggle.click() // put the theme back for the next run
    await sleep(300)
    check('widgets: no JavaScript errors', errors.length === 0, { errors })
    await context.close()
  }
  {
    const { context, page, errors } = await session('platform-admin')
    await page.goto(base + '/platform/dashboard', { waitUntil: 'networkidle' })
    const charts1 = await page.evaluate(() => document.querySelectorAll('.apexcharts-canvas').length)
    await page.goto(base + '/platform/tenants').catch(() => {})
    await page.goBack({ waitUntil: 'networkidle' })
    await sleep(500)
    const charts2 = await page.evaluate(() => ({ canvases: document.querySelectorAll('.apexcharts-canvas').length, hosts: [...document.querySelectorAll('[id^=chart], [id*=chart]')].filter((e) => e.querySelector('.apexcharts-canvas')).map((e) => e.querySelectorAll('.apexcharts-canvas').length) }))
    check('platform charts render once, also after back navigation', charts1 > 0 && charts2.canvases === charts1 && charts2.hosts.every((n) => n === 1), { charts1, charts2 })
    check('platform: no JavaScript errors', errors.length === 0, { errors })
    await context.close()
  }

  // ---------------------------------------------------------------- JavaScript disabled
  {
    const { context, page } = await session('p5-acc', { javaScriptEnabled: false })
    await page.goto(base + '/payments/refunds/create')
    const before = count('pay_refunds')
    const payment = await page.$eval('#payment_transaction_id option:nth-child(2)', (o) => o.value)
    await page.selectOption('#payment_transaction_id', payment)
    await page.fill('#amount', '1.0000')
    await page.fill('#reason', 'No-JavaScript submission check on staging data.')
    await Promise.all([page.waitForNavigation(), page.click('.card-footer button.btn-primary')])
    check('JavaScript disabled: native form submission creates exactly one record', count('pay_refunds') === before + 1 && /\/payments\/refunds\/\d+$/.test(page.url()), { url: page.url().replace(base, '') })
    await context.close()
  }
  {
    const { context, page } = await session('owner-P5', { javaScriptEnabled: false })
    await page.goto(base + '/payments/reconciliations/1')
    check('JavaScript disabled: reconciliation totals and lines still readable', /Unexplained difference/.test(await page.textContent('body')) && (await page.locator('table.msp-stack tbody tr').count()) > 0)
    await context.close()
  }
} finally {
  await browser.close()
}

fs.mkdirSync(outFile.replace(/\/[^/]+$/, ''), { recursive: true })
fs.writeFileSync(outFile, JSON.stringify({ base: base.replace(/\/\/[^/]+/, '//local'), ranAt: new Date().toISOString(), results }, null, 2))
const failed = results.filter((r) => !r.ok).length
console.log(`\n${results.length - failed}/${results.length} checks passed`)
process.exit(failed ? 1 : 0)
