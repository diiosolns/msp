// Phase 9: two-factor sign-in (V1-D10) in a real browser: enrolment with password confirmation, recovery codes,
// sign-in challenge (wrong code, right code, recovery code once), on desktop and on a phone, with no JavaScript errors.
//
//   node tools/v1/ui/two_factor_acceptance.mjs <base-url> <output-file.json> [screenshot-dir]
//
// Runs against a local server on the disposable staging database built by tests/Feature/V1/UiStagingDatasetTest.php
// (msp_ui_staging_test); it turns two-factor on for the staging owner, so rebuild the dataset before other runs.
import { createRequire } from 'node:module'
import crypto from 'node:crypto'
import fs from 'node:fs'
const { chromium } = createRequire(import.meta.url)('playwright')

const [base = 'http://127.0.0.1:8077', out = 'storage/app/private/v1-ui/two_factor.json', shots = ''] = process.argv.slice(2)
const EMAIL = 'owner-P5@example.test'
const PASSWORD = 'not-a-real-password'
const results = []
const check = (name, ok, detail = {}) => { results.push({ name, ok: !!ok, detail }); console.log(`${ok ? 'PASS' : 'FAIL'}  ${name}  ${JSON.stringify(detail)}`) }

function base32(s) {
  const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = ''
  for (const c of s.replace(/[\s=]/g, '').toUpperCase()) bits += a.indexOf(c).toString(2).padStart(5, '0')
  const bytes = []; for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2))
  return Buffer.from(bytes)
}
function totp(secret, offsetSteps = 0) {
  const step = Math.floor(Date.now() / 1000 / 30) + offsetSteps
  const msg = Buffer.alloc(8); msg.writeBigUInt64BE(BigInt(step))
  const h = crypto.createHmac('sha1', base32(secret)).update(msg).digest()
  const o = h[h.length - 1] & 0xf
  return String(((h.readUInt32BE(o) & 0x7fffffff) % 1000000)).padStart(6, '0')
}

const browser = await chromium.launch()
const errors = []
async function newPage(mobile) {
  const ctx = await browser.newContext(mobile ? { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } : { viewport: { width: 1280, height: 860 } })
  const page = await ctx.newPage()
  page.on('pageerror', e => errors.push(String(e)))
  page.on('console', m => { if (m.type() === 'error') errors.push(m.text()) })
  return page
}
async function signIn(page) {
  await page.goto(base + '/login')
  await page.fill('input[name=email]', EMAIL)
  await page.fill('input[name=password]', PASSWORD)
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')])
}
async function signOut(page) {
  await Promise.all([page.waitForNavigation(), page.evaluate(() => { const f = [...document.forms].find(f => f.action.endsWith('/logout')); f.submit() })])
}
const overflow = page => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)

// 1. Enrol on desktop.
const page = await newPage(false)
await signIn(page)
check('sign-in without two-factor reaches the workspace', !page.url().includes('/two-factor') && !page.url().endsWith('/login'), { url: new URL(page.url()).pathname })
await page.goto(base + '/profile/two-factor')
await Promise.all([page.waitForNavigation(), page.click('text=Set up two-factor sign-in')])
const askedPassword = page.url().includes('confirm-password')
if (askedPassword) {
  await page.fill('input[name=password]', PASSWORD)
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')])
  if (await page.$('text=Set up two-factor sign-in')) await Promise.all([page.waitForNavigation(), page.click('text=Set up two-factor sign-in')])
}
check('setting up asks for the password first', askedPassword)
const key = (await page.textContent('#two-factor-key') || '').trim()
check('the key is shown in groups of four', /^([A-Z2-7]{4} )+[A-Z2-7]{1,4}$/.test(key), { groups: key.split(' ').length })
await page.fill('#confirm-code', '000000')
await Promise.all([page.waitForNavigation(), page.click('form[action$="/profile/two-factor/confirm"] button')])
check('a wrong enrolment code is refused and named on the field', (await page.getAttribute('#confirm-code', 'aria-invalid')) === 'true')
await page.fill('#confirm-code', totp(key))
await Promise.all([page.waitForNavigation(), page.click('form[action$="/profile/two-factor/confirm"] button')])
const codes = await page.$$eval('ul.font-monospace li', l => l.map(x => x.textContent.trim()))
check('two-factor is on and 8 recovery codes are shown once', codes.length === 8 && !!(await page.$('text=Your account asks for a code at sign-in')), { codes: codes.length })
if (shots) await page.screenshot({ path: `${shots}/two-factor-enrolled-desktop.png`, fullPage: true })
await page.reload()
check('recovery codes are not shown again after reload', (await page.$$('ul.font-monospace li')).length === 0)
await signOut(page)

// 2. Challenge on a phone.
const phone = await newPage(true)
await signIn(phone)
check('password alone stops at the code step', new URL(phone.url()).pathname === '/two-factor')
check('code step fits a 390 px screen', (await overflow(phone)) <= 0)
if (shots) await phone.screenshot({ path: `${shots}/two-factor-challenge-mobile.png`, fullPage: true })
await phone.fill('#two-factor-code', '000000')
await Promise.all([phone.waitForNavigation(), phone.click('form[action$="/two-factor"] button[type=submit]')])
check('a wrong code is refused on the code step', new URL(phone.url()).pathname === '/two-factor' && (await phone.getAttribute('#two-factor-code', 'aria-invalid')) === 'true')
await phone.fill('#two-factor-code', totp(key, 1))
await Promise.all([phone.waitForNavigation(), phone.click('form[action$="/two-factor"] button[type=submit]')])
check('the current code signs in', !['/two-factor', '/login'].includes(new URL(phone.url()).pathname), { url: new URL(phone.url()).pathname })
await signOut(phone)

// 3. Recovery code works once.
for (const attempt of [1, 2]) {
  await signIn(phone)
  await phone.click('summary')
  await phone.fill('#two-factor-recovery', codes[0])
  await Promise.all([phone.waitForNavigation(), phone.click('form[action$="/two-factor"] button[type=submit]')])
  const path = new URL(phone.url()).pathname
  if (attempt === 1) { check('a recovery code signs in', !['/two-factor', '/login'].includes(path), { path }); await signOut(phone) }
  else check('the same recovery code is refused the second time', path === '/two-factor')
}
check('no JavaScript errors', errors.length === 0, { errors })

await browser.close()
fs.mkdirSync(out.replace(/\/[^/]+$/, ''), { recursive: true })
fs.writeFileSync(out, JSON.stringify({ base, results }, null, 2))
const passed = results.filter(r => r.ok).length
console.log(`\n${passed}/${results.length} checks passed`)
process.exit(passed === results.length ? 0 : 1)
