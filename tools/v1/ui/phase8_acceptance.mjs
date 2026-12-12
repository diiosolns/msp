// Phase 8: the Phase 7B loading and submission checks repeated on the workflows repaired in Phase 8 — branch page
// actions, institution settings (scheduled tasks), per-currency report download and failed-job retry — on desktop
// and on a phone.
//
//   node tools/v1/ui/phase8_acceptance.mjs <base-url> <output-file.json>
//
// Runs against a local server on the disposable staging database built by tests/Feature/V1/UiStagingDatasetTest.php
// (msp_ui_staging_test). It queues and fails one synthetic probe job through a real queue worker against that
// database, then retries it from the platform screen. It refuses any database whose name does not end in _test.
import { createRequire } from 'node:module'
import { execFileSync } from 'node:child_process'
import fs from 'node:fs'
const { chromium, devices } = createRequire(import.meta.url)('playwright')

const [base = 'http://127.0.0.1:8077', outFile = 'storage/app/private/v1-ui/phase8_acceptance.json'] = process.argv.slice(2)
const DB = process.env.V1_UI_DB || 'msp_ui_staging_test'
if (!/_test$/.test(DB)) throw new Error('Refusing to run against a database whose name does not end in _test')
const PASSWORD = 'not-a-real-password'

const sql = (q) => execFileSync('mysql', ['-N', '-B', DB, '-e', q]).toString().trim()
const artisan = (code) => execFileSync('php', ['-r', code], {
  env: { ...process.env, DB_DATABASE: DB, DB_URL: '', QUEUE_CONNECTION: 'database', APP_DEBUG: 'false' },
}).toString()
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
  // POST /login allows 5 sign-ins a minute per IP; wait out the limiter instead of failing the run.
  let response
  for (let attempt = 0; attempt < 4; attempt++) {
    await page.goto(base + '/login')
    await page.fill('input[name=email]', `${user}@example.test`)
    await page.fill('input[name=password]', PASSWORD)
    ;[response] = await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')])
    if (!response || response.status() !== 429) break
    await new Promise((resolve) => setTimeout(resolve, (Number(response.headers()['retry-after'] || 60) + 1) * 1000))
  }
  if (/\/login/.test(page.url())) throw new Error(`Sign-in failed for ${user}: HTTP ${response && response.status()}`)
  signedIn[user] = await context.storageState()
  await context.close()
  return signedIn[user]
}
async function as (user, options = {}) {
  const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, acceptDownloads: true, ...options, storageState: await storageFor(user) })
  const page = await context.newPage()
  const errors = []
  page.on('pageerror', (e) => errors.push(e.message))
  page.on('dialog', (d) => d.accept())
  const posts = []
  page.on('request', (r) => { if (r.method() !== 'GET') posts.push(new URL(r.url()).pathname) })
  return { context, page, errors, posts }
}
const overflow = (page) => page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
const dummyLinks = (page) => page.locator('.page-body a[href="#"]:not([data-bs-toggle])').count()

try {
  const branch = Number(sql("select id from branch_offices where name='P5 Branch Two'"))

  // ------------------------------------------------------------------ branch page: real actions only
  {
    const { context, page, errors } = await as('owner-P5')
    const r = await page.goto(`${base}/branches/${branch}`)
    const assign = page.locator('.page-body a:has-text("Assign")').first()
    const href = await assign.getAttribute('href')
    check('branch page: 200, no dummy "#" actions, Assign carries the branch', r.status() === 200 && await dummyLinks(page) === 0 && /branch_id=\d+/.test(href || ''), { status: r.status(), href })
    await Promise.all([page.waitForNavigation(), assign.click()])
    const selected = await page.locator('select[name=branch_id]').inputValue()
    check('branch page: Assign opens the assignment form with that branch selected', selected === String(branch), { url: new URL(page.url()).pathname, selected })
    await page.goto(`${base}/branches/${branch}`)
    const edit = page.locator('.page-body a:has-text("Edit")').first()
    const er = (await edit.count()) ? await page.goto(new URL(await edit.getAttribute('href'), base).href) : null
    check('branch page: Edit opens a working form', er && er.status() === 200, { status: er && er.status() })
    check('branch page: no JavaScript errors', errors.length === 0, { errors })
    await context.close()
  }

  // ------------------------------------------------------------------ settings: failure recovery, then one submission
  {
    const { context, page, errors, posts } = await as('owner-P5')
    const before = sql("select count(*) from tenant_settings where setting_key like 'scheduler.%'")
    await page.goto(`${base}/tenant/settings`)
    await page.fill('input[name="settings[scheduler.run_as_user_id]"]', '999999')
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Save settings")')])
    const body = (await page.textContent('body')).replace(/\s+/g, ' ')
    const kept = await page.inputValue('input[name="settings[scheduler.run_as_user_id]"]')
    const described = await page.getAttribute('input[name="settings[scheduler.run_as_user_id]"]', 'aria-describedby')
    const fieldError = described ? await page.textContent('#' + described) : null
    check('settings: a run-as user who is not a member is refused, input kept, error beside the field, nothing saved',
      /active staff member/i.test(body) && kept === '999999' && /active staff member/.test(fieldError || '') && sql("select count(*) from tenant_settings where setting_key like 'scheduler.%'") === before, { kept, fieldError })

    const manager = sql("select id from sys_users where email='p5-manager@example.test'")
    await page.fill('input[name="settings[scheduler.run_as_user_id]"]', manager)
    await page.selectOption('select[name="settings[scheduler.savings_accrual]"]', '1')
    posts.length = 0
    await Promise.all([page.waitForNavigation(), page.locator('button:has-text("Save settings")').dblclick()])
    const saved = sql("select concat(setting_key,'=',setting_value) from tenant_settings where setting_key in ('scheduler.run_as_user_id','scheduler.savings_accrual') order by setting_key")
    check('settings: double-click Save sends one request; scheduled savings accrual on, run as the branch manager',
      posts.filter((p) => p === '/tenant/settings').length === 1 && saved.includes(`run_as_user_id={"value":${manager}}`) && saved.includes('savings_accrual={"value":true}'), { posts, saved })
    check('settings: no JavaScript errors', errors.length === 0, { errors })
    await context.close()
  }

  // ------------------------------------------------------------------ report download with the currency summary
  {
    const { context, page } = await as('owner-P5')
    await page.goto(`${base}/reports/portfolio`)
    const link = page.locator('a[href*="/reports/download/"]').first()
    const [download] = await Promise.all([page.waitForEvent('download'), link.click()])
    const csv = fs.readFileSync(await download.path(), 'utf8')
    const [header, ...rows] = csv.replace(/^\uFEFF/, '').trim().split(/\r?\n/)
    const col = header.split(',').map((h) => h.replace(/"/g, '')).indexOf('Currency')
    check('reports: portfolio CSV downloads as a file; every row names its currency', col >= 0 && rows.length > 0 && rows.every((r) => r.split(',')[col] === 'TZS'), { file: download.suggestedFilename(), rows: rows.length, col })
    await context.close()
  }

  // ------------------------------------------------------------------ phone: repaired pages fit the screen
  {
    const { context, page, errors } = await as('owner-P5', { ...devices['iPhone 13'] })
    const widths = {}
    for (const path of [`/branches/${branch}`, '/tenant/settings', '/branches/assignments/create', '/reports/portfolio']) {
      const r = await page.goto(base + path)
      widths[path] = [r.status(), await overflow(page)]
    }
    check('mobile: repaired institution pages load and fit a 390 px screen', Object.values(widths).every(([s, o]) => s === 200 && o <= 1), widths)
    check('mobile: no JavaScript errors', errors.length === 0, { errors })
    await context.close()
  }

  // ------------------------------------------------------------------ worker failure, then retry once from the platform
  {
    artisan(`require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
      dispatch((new Tests\\Support\\FailingProbeJob)->onConnection('database'));
      Illuminate\\Support\\Facades\\Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);`)
    const uuid = sql("select uuid from sys_failed_jobs where payload like '%FailingProbeJob%' order by id desc limit 1")
    check('worker: the probe job failed through a real worker and was stored in sys_failed_jobs', /^[0-9a-f-]{36}$/.test(uuid), { uuid })

    const { context, page, errors, posts } = await as('platform-admin', { ...devices['iPhone 13'] })
    const r = await page.goto(`${base}/platform/monitoring/failed-jobs`)
    check('platform: failed jobs page on a phone lists the job and fits the screen', r.status() === 200 && (await page.content()).includes(uuid) && await overflow(page) <= 1, { status: r.status(), overflow: await overflow(page) })
    const retry = page.locator(`form[action$="/failed-jobs/${uuid}/retry"] button`)
    posts.length = 0
    await Promise.all([page.waitForNavigation(), retry.dblclick()])
    const queued = Number(sql(`select count(*) from jobs where payload like '%${uuid}%'`))
    check('platform: double-click Retry sends one request; job requeued once and removed from failed jobs',
      posts.filter((p) => p.endsWith('/retry')).length === 1 && queued === 1 && sql(`select count(*) from sys_failed_jobs where uuid='${uuid}'`) === '0', { posts, queued })
    check('platform: no JavaScript errors', errors.length === 0, { errors })
    await context.close()
    sql(`delete from jobs where payload like '%${uuid}%'`)
  }
} finally {
  await browser.close()
}

fs.mkdirSync(outFile.replace(/\/[^/]+$/, ''), { recursive: true })
fs.writeFileSync(outFile, JSON.stringify({ base: base.replace(/\/\/[^/]+/, '//local'), ranAt: new Date().toISOString(), results }, null, 2))
const failed = results.filter((r) => !r.ok).length
console.log(`\n${results.length - failed}/${results.length} checks passed`)
process.exit(failed ? 1 : 0)
