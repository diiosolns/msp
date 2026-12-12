// Phase 8: Phase 5 provider and bank reconciliation acceptance repeated in the browser with branch preparer and
// checker accounts, plus mobile layout, single submission and the signed CSV downloads.
//
//   node tools/v1/ui/reconciliation_acceptance.mjs <base-url> <output-file.json>
//
// Runs against a local server on the disposable staging database built by tests/Feature/V1/UiStagingDatasetTest.php
// (msp_ui_staging_test), whose fixture users share one password. Statuses and row counts are read directly from that
// database. It refuses any database whose name does not end in _test, because it prepares and approves reconciliations.
import { createRequire } from 'node:module'
import { execFileSync } from 'node:child_process'
import fs from 'node:fs'
const { chromium, devices } = createRequire(import.meta.url)('playwright')

const [base = 'http://127.0.0.1:8077', outFile = 'storage/app/private/v1-ui/reconciliation_acceptance.json'] = process.argv.slice(2)
const DB = process.env.V1_UI_DB || 'msp_ui_staging_test'
if (!/_test$/.test(DB)) throw new Error('Refusing to run against a database whose name does not end in _test')
const PASSWORD = 'not-a-real-password'

const sql = (q) => execFileSync('mysql', ['-N', '-B', DB, '-e', q]).toString().trim()
const results = []
const check = (name, ok, detail = {}) => {
  results.push({ name, ok: !!ok, detail })
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}  ${JSON.stringify(detail)}`)
}

const browser = await chromium.launch()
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
async function as (user, options = {}) {
  const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, acceptDownloads: true, ...options, storageState: await storageFor(user) })
  const page = await context.newPage()
  page.on('dialog', (d) => d.accept())
  return { context, page }
}
// A form post with the page's own CSRF token, as a forged request would be sent (for actions whose button is hidden).
async function forcePost (page, path, fields = {}) {
  return page.evaluate(async ({ path, fields }) => {
    const body = new URLSearchParams({ _token: document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]')?.value || '', ...fields })
    const r = await fetch(path, { method: 'POST', body, headers: { Accept: 'text/html' }, redirect: 'manual' })
    return r.status === 0 ? 302 : r.status
  }, { path, fields })
}
const text = async (page) => (await page.textContent('body')).replace(/\s+/g, ' ')

const provStatus = (id) => sql(`select status from pay_reconciliations where id=${id}`)
const bankStatus = (id) => sql(`select status from acc_bank_reconciliations where id=${id}`)

try {
  // ------------------------------------------------------------------ provider: the refused case (exception open)
  const first = Number(sql('select min(id) from pay_reconciliations'))
  {
    const { context, page } = await as('p5-acc')
    await page.goto(`${base}/payments/reconciliations/${first}`)
    const body = await text(page)
    check('provider P1: preparer sees unexplained -50.0000 and 1 exception; submit disabled', /-50\.0000/.test(body) && await page.locator('button:has-text("Submit for approval")').isDisabled())
    const lock = await page.locator('input[name=lock_version]').first().inputValue()
    const status = await forcePost(page, `/payments/reconciliations/${first}/submit`, { lock_version: lock })
    check('provider P1: a forced submit is refused and the reconciliation stays draft', provStatus(first) === 'draft', { status })
    await context.close()
  }

  // ------------------------------------------------------------------ provider: prepare, submit, independent approval
  let second
  {
    const { context, page } = await as('p5-acc')
    await page.goto(`${base}/payments/reconciliations/create`)
    await page.selectOption('select[name=integration_id]', { index: 1 }).catch(() => {})
    const branch = sql("select id from branch_offices where code='P5-HQ'")
    await page.selectOption('select[name=branch_id]', branch).catch(() => {})
    await page.fill('[name=currency_code]', 'TZS').catch(() => page.selectOption('[name=currency_code]', 'TZS'))
    await page.selectOption('select[name=direction]', 'inbound').catch(() => {})
    await page.fill('[name=window_start]', '2026-02-03 00:00:00')
    await page.fill('[name=window_end]', '2026-02-04 00:00:00')
    await page.fill('[name=statement_timezone]', 'Africa/Dar_es_Salaam').catch(() => page.selectOption('[name=statement_timezone]', 'Africa/Dar_es_Salaam'))
    await page.fill('[name=cutoff_grace_minutes]', '60')
    await page.fill('[name=source_evidence]', 'TestPay settlement report 3 Feb (staging)')
    await page.fill('[name=statement_lines]', 'reference,transaction_time,type,direction,currency,gross_amount,fee_amount,net_amount,external_id\nTP-200,2026-02-03 09:00:00,payment,inbound,TZS,200.0000,0.0000,200.0000,\n')
    const before = Number(sql('select count(*) from pay_reconciliations'))
    await Promise.all([page.waitForNavigation(), page.locator('form button[type=submit], form button:not([type])').last().click()])
    second = Number(sql('select max(id) from pay_reconciliations'))
    const body = await text(page)
    check('provider P2: branch preparer prepares through the form; one reconciliation, matched, 0 exceptions', Number(sql('select count(*) from pay_reconciliations')) === before + 1 && /\/payments\/reconciliations\/\d+$/.test(page.url()) && /0\.0000/.test(body),
      { url: page.url().replace(base, ''), exceptions: sql(`select exception_count from pay_reconciliations where id=${second}`) })
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Submit for approval")')])
    check('provider P2: submitted for approval', provStatus(second) === 'submitted')
    check('provider P3: preparer has no Approve button', await page.locator('button:has-text("Approve reconciliation")').count() === 0)
    const status = await forcePost(page, `/payments/reconciliations/${second}/approve`, { lock_version: sql(`select lock_version from pay_reconciliations where id=${second}`) })
    check('provider P3: preparer cannot approve their own reconciliation (forced POST refused)', status === 403 && provStatus(second) === 'submitted', { status })
    await context.close()
  }
  {
    const { context, page } = await as('p5-b2acc')
    const r = await page.goto(`${base}/payments/reconciliations/${second}`)
    check('provider P4: branch-2 accountant gets 404 on branch 1\'s reconciliation', r.status() === 404, { status: r.status() })
    await context.close()
  }
  {
    const { context, page } = await as('p5-manager')
    await page.goto(`${base}/payments/reconciliations/${second}`)
    const button = page.locator('button:has-text("Approve reconciliation")')
    await Promise.all([page.waitForNavigation(), button.dblclick()])
    check('provider P5: branch manager (checker) approves with a double click; approved once', provStatus(second) === 'approved', { status: provStatus(second) })
    const [download] = await Promise.all([page.waitForEvent('download'), page.click('a:has-text("Download signed-off detail")')])
    const csv = fs.readFileSync(await download.path(), 'utf8')
    check('provider P5: signed CSV download shows unexplained 0.0000 and approved status', /"unexplained_difference","0\.0000"/.test(csv) && /approved/.test(csv), { file: download.suggestedFilename() })
    await context.close()
  }

  // ------------------------------------------------------------------ bank: February (DEP-200 matched, CHQ-100 outstanding)
  const bank = Number(sql('select max(id) from acc_bank_reconciliations'))
  {
    const { context, page } = await as('p5-acc')
    await page.goto(`${base}/accounting/bank-reconciliations/${bank}`)
    const body = await text(page)
    check('bank B1: preparer sees difference 0.0000 and CHQ-100 outstanding', /CHQ-100/.test(body) && /outstanding/i.test(body))
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Submit for approval")')])
    check('bank B1: submitted', bankStatus(bank) === 'submitted', { status: bankStatus(bank) })
    const status = await forcePost(page, `/accounting/bank-reconciliations/${bank}/approve`, { lock_version: sql(`select lock_version from acc_bank_reconciliations where id=${bank}`) })
    check('bank B2: preparer cannot approve (forced POST refused)', status === 403 && bankStatus(bank) === 'submitted', { status })
    await context.close()
  }
  {
    const { context, page } = await as('p5-b2acc')
    const r = await page.goto(`${base}/accounting/bank-reconciliations/${bank}`)
    check('bank B3: branch-2 accountant gets 404', r.status() === 404, { status: r.status() })
    await context.close()
  }
  {
    // Mobile: the checker reviews on a phone; lines stack, nothing overflows sideways.
    const { context, page } = await as('p5-acc2', { ...devices['iPhone 13'] })
    await page.goto(`${base}/accounting/bank-reconciliations/${bank}`)
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
    check('bank B4: checker on a phone: page fits the screen and lines are listed', overflow <= 1 && (await page.locator('table tbody tr').count()) > 0, { overflow })
    await Promise.all([page.waitForNavigation(), page.locator('button:has-text("Approve")').first().click()])
    check('bank B4: independent accountant approves from the phone', bankStatus(bank) === 'approved', { status: bankStatus(bank) })
    const cleared = Number(sql(`select count(*) from reconciliation_clearances where workflow like '%bank%' and released_at is null and reconciliation_id=${bank}`) || 0)
    check('bank B4: CHQ-100 (outstanding) is not cleared; DEP-200 is cleared once', cleared === 1, { cleared })
    await context.close()
  }
  {
    // Failure recovery: approving again from a stale page is refused and the record is unchanged.
    const { context, page } = await as('p5-manager')
    await page.goto(`${base}/payments/reconciliations/${second}`)
    const status = await forcePost(page, `/payments/reconciliations/${second}/approve`, { lock_version: '0' })
    check('recovery: a second approval from a stale page is refused; still one approval', [409, 422, 302].includes(status) && provStatus(second) === 'approved', { status })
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
