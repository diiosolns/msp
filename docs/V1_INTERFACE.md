# V1 Phase 7B — Interface and page loading

Phase 7B keeps the existing Laravel/Tabler structure, routes, form names, filters, pagination, permissions,
theme settings and print layouts. It changes four things:

- **Shared layouts** load only the assets that every page uses. Chart and select libraries load only on the pages that use them.
- **Loading feedback** is progressive: a slim, delayed progress bar for ordinary navigation, and a pending label on the control that submitted a form.
- **Key screens** have a consistent hierarchy: title and status, actions, breadcrumbs, and amounts right-aligned with their currency. Their tables stay readable on phones.
- **Forms** link their errors to their fields, and focus moves to the first invalid field.

No JavaScript framework, build step or AJAX conversion was added.

## 1. Measurement method

| Item | Value |
|---|---|
| Data | Disposable database `msp_ui_staging_test`, built through the real screens by `tests/Feature/V1/UiStagingDatasetTest.php` (run with `V1_UI_STAGING=1`). Synthetic users `*@example.test`, synthetic clients, no customer data. |
| Server | `php artisan serve` with `APP_DEBUG=false`, file session and cache, on 127.0.0.1. No compression, because `artisan serve` does not apply `.htaccess`. |
| Capture | `node tools/v1/ui/capture.mjs <base> <out> <label>` signs in, **disables the browser cache** (CDP), loads each screen until the network is idle, and writes full-page PNGs plus `network.json`. That file holds every request with its encoded body + header bytes. |
| Devices | Desktop 1440×900 and mobile 390×844 (touch), same routes and the same cache setting before and after. |
| Screens | Tenant dashboard `/dashboard`, client/KYC `/clients/1`, loan detail `/loans/accounts/1`, savings `/savings/accounts/1`, payment (provider) reconciliation `/payments/reconciliations/1`, bank reconciliation `/accounting/bank-reconciliations/1`, platform dashboard `/platform/dashboard`. |

Raw outputs (`storage/app/private/v1-ui/{before,after}`) are git-ignored. Six compressed screenshots are committed in
[`docs/v1/ui/`](v1/ui/) (synthetic data only).

## 2. Before and after (same route, device and cache setting)

The transferred figures are uncompressed, as served by `artisan serve`. The gzip estimate gzips each static file from
disk (level 6) and takes the HTML at 12.5 %, its measured ratio on three authenticated pages. That is roughly what
Apache sends with the new `mod_deflate` rules in `public/.htaccess`.

| Screen | Device | Requests before → after | Transferred KiB before → after | Gzip estimate KiB before → after |
|---|---|---|---|---|
| tenant-dashboard | desktop | 16 → 8 | 2270.5 → 1001.6 | 504.1 → 156.0 |
| client-kyc | desktop | 16 → 11 | 2262.8 → 1067.4 | 503.2 → 176.0 |
| loan-detail | desktop | 16 → 8 | 2259.7 → 992.9 | 502.8 → 154.9 |
| savings-account | desktop | 16 → 8 | 2255.0 → 988.6 | 502.2 → 154.4 |
| provider-reconciliation | desktop | 16 → 8 | 2257.0 → 989.3 | 502.5 → 154.5 |
| bank-reconciliation | desktop | 16 → 8 | 2256.5 → 990.5 | 502.4 → 154.6 |
| platform-dashboard | desktop | 16 → 10 | 2232.1 → 1859.1 | 499.3 → 402.4 |

Mobile figures are identical, because the same files load on every device.

- **Ordinary pages** (loan, savings, both reconciliations) no longer load chart or map payloads.
- **Tenant dashboard** loads ApexCharts only when its trend has data; the staging dataset's 30-day trend is empty.
- **Client/KYC** now really loads Tom Select. Before, the reference pointed to a missing file (V1‑D79).
- **Platform dashboard** loads ApexCharts (877 KiB) because it draws two charts.

Before: every page had a 404 for `assets/tabler/preview/css/demo.min.css`, and client/KYC had two more 404s (the Tom Select files). After: no console errors on any screen.

The HTML document itself shrank from about 270 KiB to about 210–224 KiB. The demo modal, the demo chart and map initialisers, and the floating settings button are gone.

## 3. Asset inventory

### Kept on every page (tenant and platform layout, sign-in layout)

| Asset | Why |
|---|---|
| `tabler.min.css`, `tabler.min.js` | Base components (dropdowns, offcanvas, tabs, collapse) |
| `tabler-themes.min.css` | Theme settings (colour, font, radius) |
| `assets/msp/msp.css`, `assets/msp/msp.js` (new, ~7 KiB + ~14 KiB) | Progress bar, pending states, table labels, money/status styles |
| Inline theme script, notifications close handler | Theme persistence and the notifications panel |

### Removed from the shared layouts

| Asset | Size | Reason |
|---|---|---|
| `libs/apexcharts/dist/apexcharts.min.js` | 876 KiB | Used only by the platform dashboard and the tenant dashboard trend, which now push it |
| `libs/jsvectormap` js + css, `maps/world.js`, `maps/world-merc.js` | 239 KiB | Only used by the Tabler demo map; no view has a map |
| 10 inline demo initialisers (`chart-visitors`, `chart-active-users-4`, `chart-revenue-bg`, `chart-new-clients`, `chart-active-users`, `chart-mentions`, `traffic-summary-legend`, `map-world`, `chart-development-activity`, …) | ~38 KiB of HTML | No view contains those element ids |
| `tabler-flags`, `tabler-socials`, `tabler-payments`, `tabler-vendors`, `tabler-marketing` css | 130 KiB | No authenticated or sign-in view uses flag, social or payment icons. `tabler-vendors` (styles for third-party libraries) now loads with the charts or Tom Select partial. The public marketing layout keeps its original CSS set; only its missing `demo.min.css` was replaced by `msp.css`. |
| `preview/css/demo.min.css` | 404 | File does not exist |
| Demo `#modal-report` | 5.5 KiB of HTML | Demo content |

### Moved to Blade stacks (`@push('styles')` / `@push('scripts')`, rendered once with `@once`)

| Partial | Loads | Used by |
|---|---|---|
| `partials/assets/charts.blade.php` | `tabler-vendors.min.css`, `apexcharts.min.js` (defer) | `platform/dashboard/index`, `dashboard/partials/trend` (only when the trend has data) |
| `partials/assets/tom-select.blade.php` | `tom-select.bootstrap5.min.css`, `tabler-vendors.min.css`, `tom-select.base.min.js` (defer) | Clients create/edit/index/show, KYC queue, client documents create/edit, journals index/show/form |

Each page initialiser is pushed into the same `scripts` stack, after its library. The tenant and platform layouts had
no `@stack('scripts')` before, so the dashboard charts pushed by those pages never rendered (V1‑D76).

## 4. Loading feedback (`public/assets/msp/msp.js`)

### Navigation

- **When the bar shows:** a 3 px bar at the top appears 150 ms after an ordinary same-tab link click or form submission. It never shows a percentage.
- **When it is skipped:**
  - modified clicks (Ctrl/Cmd/Shift/Alt, middle button);
  - any `target` other than `_self`, `download` links and `data-bs-toggle` controls;
  - `#` anchors and same-page hash links;
  - `mailto:`, `tel:`, `javascript:`, `data:` and `blob:` links, and other origins;
  - export, download, print, csv, xlsx and pdf paths or query parameters;
  - anything marked `data-msp-no-progress`.
- **Clearing:** after 20 s, on Esc, and on back/forward restoration (`pageshow` persisted).
- Native navigation is untouched.

### Form submission

After the browser's own validation and any `confirm()` returns true, the activated control:

- shows a contextual label from `data-pending-label`, or one derived from its text ("Submit for approval" → "Submitting for approval…");
- is marked `aria-disabled` but **not disabled**, so its `name`/`value` is still submitted;
- keeps keyboard focus, and the label is announced once in a polite live region.

Further submissions of that form are blocked until the page changes. If a confirmation is cancelled, nothing changes.

### Slow server

After 15 s, a POST form shows: "Still waiting for the server. Do not submit again …", with a **Check status** link when the
form names one (`data-msp-check-url`). Forms that name one: the refund request, savings deposit and withdrawal, loan
repayment and disbursement. A financial POST is never replayed.

"Posted" and "Approved" appear only in the server's own response. Server-side idempotency and maker/checker are unchanged.

### Failure and restoration

Busy states clear on validation failure (a new page), back/forward restoration, Esc and offline errors. After a validation
failure, focus moves to the first `.is-invalid` field.

### Reduced motion and print

`prefers-reduced-motion` gives a static bar and static spinners. Nothing blocks the screen. In print, the bar,
breadcrumbs, live region and slow notice are hidden.

### No JavaScript

Every form and link works natively.

### Asynchronous panels

The application has none: no view uses `fetch` or XHR. The rules for busy regions, skeletons and stale responses are
therefore implemented only as styles (`.msp-skeleton`, `aria-busy`) for future use. No page was converted to AJAX (D‑38).

## 5. Visual hierarchy

| Element | Implementation |
|---|---|
| Breadcrumbs | Derived from the permission-filtered sidebar menu (`partials/sidebar.blade.php` → `partials/breadcrumbs.blade.php`), so they show only links the user may open; the current page is the page title with `aria-current` |
| Page header | `<x-ui.page-header title pretitle subtitle>` with `status`, `meta` and `actions` slots; actions wrap below the title on small screens |
| Money | `<x-ui.money :amount :currency :decimals>` / `App\Support\Ui\Money` — stored decimal string shown exactly with thousands separators, or rounded half away from zero on its digits; no float; currency code before the figure; negatives in red with a minus sign |
| Status | `<x-ui.status :status :label>` — text badge with a dot; colour is a hint only |
| Responsive tables | `table.msp-stack` turns rows into labelled blocks under 768 px, so no column is hidden. The labels come from the table headers. Scrolling tables get a keyboard-focusable region with an accessible name and edge shadows. |
| Forms | `x-forms.*` components link labels, `aria-invalid` and `aria-describedby` to the error; required fields marked. The money input accepts up to 4 decimals (`inputmode=decimal`), where it previously used `step=0.01` |

### Screens updated

| Screen | Changes |
|---|---|
| Provider reconciliation | Status; totals with currency; unexplained difference and open exceptions emphasised; the blocking warning stays visible; lines table stacked on mobile, including its investigation, rematch and timing actions |
| Bank reconciliation | Bank side, book side and difference with currency; statement and book items stacked |
| Savings account | Header with account number, status and actions; balances with currency; transactions and holds with status badges |
| Loan account | Exact balances (no float rounding); status badges; tables stacked |
| Client | Name as title with KYC status; collateral value right-aligned |
| Refund request | Errors linked; contextual pending label; check-status link |

The sign-in layout and the public marketing pages also use `msp.css` and `msp.js`.

## 6. Acceptance (`tools/v1/ui/acceptance.mjs`)

The script runs in Chromium against the staging server. It counts financial rows directly in `msp_ui_staging_test`, and refuses any database whose name does not end in `_test`. Run: `node tools/v1/ui/acceptance.mjs http://127.0.0.1:8077 storage/app/private/v1-ui/acceptance.json`. Result: **28/28 checks passed**.

| Check | Outcome |
|---|---|
| Fast navigation (answer < delay) | no bar |
| Throttled navigation (1.5 s) | bar after 151 ms, no percentage |
| Export download | browser download, no bar, page unchanged |
| Ctrl/Cmd click | new tab, no bar |
| Back / forward | no stale bar or busy state |
| Offline submit, then back | no row created; form usable; deliberate resubmission online creates exactly one deposit instruction |
| Invalid form (server validation) | focus on `#amount`, `aria-invalid`, error linked, input kept, busy cleared |
| Keyboard Enter submit | "Submitting refund for approval…" on the button, focus kept in the field, announced once |
| Repeated submit on a slow server (Enter + click while pending) | 1 POST, 1 refund row |
| Refund approval by an independent approver | confirm cancelled → nothing sent; accepted → "Approving…", then one decision; "Approved" only from the server |
| Savings approval by the checker | 1 POST, "Approving…", status approved |
| Reduced motion | bar static (`animation: none`) |
| Mobile 390 px, four financial screens | all stacked cells labelled and on screen, no page overflow |
| Tom Select | one wrapper per select, also after back navigation |
| Theme toggle, theme settings panel, notifications | each responds once |
| Platform charts | two charts, one canvas each, also after back navigation |
| JavaScript disabled | refund form submits natively, one record; reconciliation readable |
| JavaScript errors | none |

PHP feature test `InterfaceLayoutTest` (MariaDB) checks:

- the shared assets, breadcrumbs and settings trigger;
- the absence of chart, map and demo assets on ordinary pages;
- page assets rendered once and before their initialisers;
- bank reconciliation lines shown without a period filter (and an explicit period still honoured);
- linked form errors;
- the exact money formatting.

## 7. Deployment on cPanel

There is no Node build. `vite.config.js` and Tailwind are present, but no view uses `@vite`. All assets are static files under `public/`:

1. Upload the changed files in the application folder, including `public/assets/msp/` and `public/.htaccess`. Tabler files are unchanged.
2. If the domain's document root is not `public/`, copy `public/assets/msp/` and the `.htaccess` rules to the document root used today.
3. Run `php artisan view:clear` and then `php artisan view:cache` from cPanel Terminal or a one-off cron job.
4. Cache busting is automatic: `App\Support\Ui\Asset::url()` appends `?v=<file modification time>`, so a re-upload changes the URL.
5. `.htaccess` enables `mod_deflate` (HTML, CSS, JS, JSON, SVG, CSV) and `mod_expires` (CSS/JS 7 days, images and fonts 30 days; HTML not cached) when the modules exist. They are inside `<IfModule>`, so a host without them simply skips them.
6. Check: sign in, open a reconciliation, and confirm in the browser's network panel that there are 8 requests and no 404s.

## 8. Defects and decisions

Phase 9D: decision D‑39 replaced the shipped theme panel with *Institution branding* (accent colour, font, grey tone, corner radius saved for the whole institution; layout options fixed; light/dark personal); see the matrix. Defects V1‑D76…D84 and decisions D‑36…D‑39 are in [`V1_WORKFLOW_MATRIX.md`](V1_WORKFLOW_MATRIX.md).
