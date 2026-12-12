<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Services\Reports\ReportBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Phase 8 regressions found while walking the workflow matrix (docs/V1_WORKFLOW_MATRIX.md, V1‑D85 onwards). */
final class Phase8RegressionTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** V1‑D30: report summaries never add amounts in different currencies. */
    public function test_report_summaries_are_per_currency(): void
    {
        $this->bootPhase7();
        [, $loan] = $this->approvedLoan('300000', 3);
        $this->disburse($loan);
        $tzs = $this->loanRow($loan);

        // One summary line set while every loan is in TZS.
        $this->actingAs($this->u['owner']);
        app(\App\Support\TenantContext::class)->set($this->t->id);
        $summary = app(ReportBuilder::class)->summary('portfolio', app(ReportBuilder::class)->filters([]));
        $this->assertSame('TZS', $summary['Currency']);
        $this->assertSame('300000.0000', $summary['Principal outstanding']);

        // A second loan, relabelled USD (reporting fixture only: no journal or balance check reads it).
        [, $second] = $this->approvedLoan('500000', 3);
        DB::table('loan_accounts')->where('id', $second)->update(['currency_code' => 'USD', 'principal_outstanding' => '120.0000']);
        $this->actingAs($this->u['owner']);
        app(\App\Support\TenantContext::class)->set($this->t->id);

        $summary = app(ReportBuilder::class)->summary('portfolio', app(ReportBuilder::class)->filters([]));
        $this->assertArrayNotHasKey('Principal outstanding', $summary, 'A mixed-currency total must not be shown.');
        $this->assertSame('300000.0000', $summary['Principal outstanding (TZS)']);
        $this->assertSame('120.0000', $summary['Principal outstanding (USD)']);

        $regulatory = app(ReportBuilder::class)->regulatory(app(ReportBuilder::class)->filters([]))->where('Indicator', 'Outstanding loan principal')->values();
        $this->assertSame([['TZS', '300000.0000'], ['USD', '120.0000']], $regulatory->map(fn ($r) => [$r['Unit'], $r['Value']])->all());

        app(\App\Support\TenantContext::class)->clear();
        $this->asMember($this->u['owner'], $this->t->id)->get(route('reports.portfolio.index'))->assertOk()->assertSee('Principal outstanding (USD)')->assertSee('120');
        $this->assertSame($tzs->currency_code, 'TZS');

        // V1‑D90: each exported row names its currency, so the file never mixes unlabeled amounts.
        $csv = $this->asMember($this->u['owner'], $this->t->id)
            ->get(route('reports.download', ['type' => 'portfolio', 'format' => 'csv']))->assertOk()->streamedContent();
        $lines = array_values(array_filter(preg_split('/\R/', ltrim($csv, "\u{FEFF}"))));
        $header = str_getcsv($lines[0]);
        $currency = array_search('Currency', $header, true);
        $this->assertNotFalse($currency, 'The export has a Currency column.');
        $byCurrency = collect(array_slice($lines, 1))->map(fn ($line) => str_getcsv($line))
            ->mapWithKeys(fn ($row) => [$row[$currency] => $row[array_search('Principal outstanding', $header, true)]])->all();
        $this->assertSame(['TZS' => '300000.0000', 'USD' => '120.0000'], $byCurrency);
    }

    /** V1‑D89: a refused institution setting keeps what was typed and shows its error beside the field. */
    public function test_refused_setting_keeps_the_input_and_names_the_field(): void
    {
        $this->bootPhase5();
        $owner = fn () => $this->asMember($this->u['owner'], $this->t->id);
        $current = collect(config('tenant_management.settings'))->map(fn ($d) => $d['type'] === 'boolean' ? 0 : ($d['default'] ?? $d['min'] ?? 0))->all();

        // Each integer is checked against its own range (not a blanket 0–3650) and the message names the setting.
        $owner()->from(route('tenant.settings.index'))
            ->put(route('tenant.settings.update'), ['settings' => ['scheduler.run_as_user_id' => '2147483648'] + $current])
            ->assertSessionHasErrors(['settings.scheduler.run_as_user_id' => 'The Scheduled tasks run as staff member (user id, 0 = none) field must be between 0 and 2147483647.']);

        // 999999 is inside the range but not a member: refused by the service, input kept.
        $html = $owner()->from(route('tenant.settings.index'))->followingRedirects()
            ->put(route('tenant.settings.update'), ['settings' => ['scheduler.run_as_user_id' => '999999'] + $current])
            ->assertOk()->getContent();
        $this->assertSame(0, DB::table('tenant_settings')->where('tenant_id', $this->t->id)->where('setting_key', 'scheduler.run_as_user_id')->count());
        $this->assertMatchesRegularExpression('/<input id="setting-scheduler-run-as-user-id"[^>]*value="999999"[^>]*aria-invalid="true"/', $html);
        $this->assertStringContainsString('id="setting-scheduler-run-as-user-id-error">Choose an active staff member of this institution.', $html);
    }

    /** V1‑D86: a user whose created_at is NULL (production rows) opened users/{user} with a 500. */
    public function test_user_profile_opens_when_the_creation_date_is_unknown(): void
    {
        $this->bootPhase5();
        DB::table('sys_users')->where('id', $this->u['acc']->id)->update(['created_at' => null]);
        // users/{id} takes the membership id (tenant_users.id), not the user id.
        $membership = DB::table('tenant_users')->where('tenant_id', $this->t->id)->where('user_id', $this->u['acc']->id)->value('id');
        $this->asMember($this->u['owner'], $this->t->id)->get(route('users.show', $membership))->assertOk()->assertSee('p5-acc');
    }

    /** V1‑D87: write-off finalize for an unknown or foreign id is a 404, not "journal not posted". */
    public function test_write_off_finalize_of_an_unknown_id_is_not_found(): void
    {
        $this->bootPhase7();
        $this->as('manager')->post(route('loans.write-offs.finalize', 999999))->assertNotFound();
    }

    /** Control totals (v1:control-totals) agree after loans and savings went through the screens. */
    public function test_control_totals_agree_after_real_workflows(): void
    {
        $this->bootPhase7();
        [, $loan] = $this->approvedLoan('300000', 3);
        $this->disburse($loan);
        $this->travelTo6('2026-03-05 10:00:00');
        $this->receipt($loan, '110000.0000', 'RCPT-CT-1');
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '250000.0000', 'SDEP-CT-1');

        $path = storage_path('framework/testing-control-totals.json');
        $this->artisan('v1:control-totals', ['--tenant' => $this->t->id, '--json' => $path])->assertSuccessful();
        $out = json_decode((string) file_get_contents($path), true);
        @unlink($path);
        $i = $out['institutions'][0];
        $this->assertSame(0, $out['differences'], json_encode($i));
        $this->assertSame(['agrees'], array_values(array_unique(array_column($i['loan_portfolio'], 'state'))));
        $this->assertSame($this->loanRow($loan)->principal_outstanding, $i['loan_portfolio'][0]['subledger']);
        $this->assertSame('250000.0000', $i['savings'][0]['subledger']);
        $this->assertSame(['agrees'], array_values(array_unique(array_column($i['savings'], 'state'))));
        $this->assertSame(['balanced'], array_values(array_unique(array_column($i['trial_balance'], 'state'))));
    }

    /** V1‑D88: the branch page's "Assign Employees" and "Print / Export" were placeholder links (href="#"). */
    public function test_branch_page_actions_are_real(): void
    {
        $this->bootPhase5();
        $page = $this->asMember($this->u['owner'], $this->t->id)->get(route('branches.show', $this->t->branch_id))->assertOk();
        $page->assertSee(route('branches.assignments.create', ['branch_id' => $this->t->branch_id]), false)->assertDontSee('href="#" class="btn', false);
        $this->asMember($this->u['owner'], $this->t->id)->get(route('branches.assignments.create', ['branch_id' => $this->t->branch_id]))
            ->assertOk()->assertSee('value="' . $this->t->branch_id . '" selected', false);
    }
}
