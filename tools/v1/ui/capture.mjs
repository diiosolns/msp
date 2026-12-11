// Phase 7B: screenshots and network totals for the key screens, for before/after comparison.
//
//   node tools/v1/ui/capture.mjs <base-url> <output-dir> [label]
//
// Runs against a local server on the synthetic staging database (tests/Feature/V1/UiStagingDatasetTest.php).
// Every page is loaded in the same way: logged in, browser cache disabled, until the network is idle.
// Request counts and transferred bytes (encoded body + headers) include every request the page made.
import { createRequire } from 'node:module'
const { chromium } = createRequire(import.meta.url)('playwright')
import fs from 'node:fs'
import path from 'node:path'

const [base = 'http://127.0.0.1:8077', out = 'storage/app/private/v1-ui/run', label = 'run'] = process.argv.slice(2)
const PASSWORD = 'not-a-real-password' // fixture password of the disposable staging users (MariaDbTestCase::user)

const pages = [
  { key: 'tenant-dashboard', user: 'owner-P5', path: '/dashboard' },
  { key: 'client-kyc', user: 'owner-P5', path: '/clients/1' },
  { key: 'loan-detail', user: 'owner-P5', path: '/loans/accounts/1' },
  { key: 'savings-account', user: 'owner-P5', path: '/savings/accounts/1' },
  { key: 'provider-reconciliation', user: 'owner-P5', path: '/payments/reconciliations/1' },
  { key: 'bank-reconciliation', user: 'owner-P5', path: '/accounting/bank-reconciliations/1' },
  { key: 'platform-dashboard', user: 'platform-admin', path: '/platform/dashboard' },
]
const devices = {
  desktop: { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 },
  mobile: { viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, isMobile: true, hasTouch: true },
}

fs.mkdirSync(out, { recursive: true })
const browser = await chromium.launch()
const results = []
for (const [device, options] of Object.entries(devices)) {
  for (const user of [...new Set(pages.map((p) => p.user))]) {
    const context = await browser.newContext(options)
    const page = await context.newPage()
    await page.goto(base + '/login')
    await page.fill('input[name=email]', `${user}@example.test`)
    await page.fill('input[name=password]', PASSWORD)
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')])
    const cdp = await context.newCDPSession(page)
    await cdp.send('Network.enable')
    await cdp.send('Network.setCacheDisabled', { cacheDisabled: true })
    for (const p of pages.filter((p) => p.user === user)) {
      const requests = []
      const errors = []
      const onFinished = async (req) => {
        const sizes = await req.sizes().catch(() => null)
        requests.push({ url: req.url().replace(base, ''), type: req.resourceType(), bytes: sizes ? sizes.responseBodySize + sizes.responseHeadersSize : 0 })
      }
      const onError = (e) => errors.push(String(e.message || e))
      const onConsole = (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()) }
      page.on('requestfinished', onFinished)
      page.on('pageerror', onError)
      page.on('console', onConsole)
      const response = await page.goto(base + p.path, { waitUntil: 'networkidle' })
      await page.waitForTimeout(300)
      page.off('requestfinished', onFinished)
      page.off('pageerror', onError)
      page.off('console', onConsole)
      const file = path.join(out, `${p.key}-${device}.png`)
      await page.screenshot({ path: file, fullPage: true })
      const byType = {}
      for (const r of requests) {
        byType[r.type] ??= { count: 0, bytes: 0 }
        byType[r.type].count++
        byType[r.type].bytes += r.bytes
      }
      results.push({ label, page: p.key, device, status: response.status(), url: p.path, requests: requests.length,
        bytes: requests.reduce((s, r) => s + r.bytes, 0), byType, errors, urls: requests.map((r) => `${r.type} ${r.bytes} ${r.url}`) })
      console.log(`${label} ${device.padEnd(7)} ${p.key.padEnd(24)} ${response.status()} ${String(requests.length).padStart(3)} req ${(requests.reduce((s, r) => s + r.bytes, 0) / 1024).toFixed(1).padStart(8)} KiB ${errors.length ? 'ERRORS ' + errors.length : ''}`)
    }
    await context.close()
  }
}
await browser.close()
fs.writeFileSync(path.join(out, 'network.json'), JSON.stringify(results, null, 2))
