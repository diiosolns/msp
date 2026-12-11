<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Support\Ui\Money;

/**
 * Phase 7B: shared layout assets, breadcrumbs, page-specific asset stacks, accessible form errors and the
 * money display used on reconciliation and account screens. Browser behaviour (progress bar, pending submit
 * states, history, offline, mobile, JavaScript disabled) is covered by tools/v1/ui/acceptance.mjs.
 */
final class InterfaceLayoutTest extends MariaDbTestCase
{
    use Phase5Fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPhase5();
    }

    public function test_ordinary_pages_load_only_shared_assets_and_show_breadcrumbs(): void
    {
        $html = $this->as('acc')->get(route('payments.reconciliations.index'))->assertOk()->getContent();

        foreach (['apexcharts', 'jsvectormap', 'world-merc', 'maps/world', 'demo.min.css', 'tabler-marketing', 'tabler-payments', 'tabler-flags', 'tabler-socials', 'tom-select'] as $unused) {
            $this->assertStringNotContainsString($unused, $html, "$unused must only load on pages that use it");
        }
        $this->assertMatchesRegularExpression('#assets/msp/msp\.css\?v=\d+#', $html);
        $this->assertMatchesRegularExpression('#assets/msp/msp\.js\?v=\d+" defer#', $html);
        $this->assertStringContainsString('aria-label="Breadcrumb"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('data-msp-i18n=', $html);
        // The demo report modal and the floating settings button are gone; the settings panel is reachable from the navbar.
        $this->assertStringNotContainsString('id="modal-report"', $html);
        $this->assertStringContainsString('id="offcanvas-settings"', $html);
        $this->assertStringContainsString('msp-settings-trigger', $html);
    }

    public function test_page_specific_assets_render_once_through_the_layout_stacks(): void
    {
        $this->allow($this->u['acc'], 'clients.create', $this->t->branch_id);
        $response = $this->as('acc')->get(route('clients.create'));
        if ($response->status() === 403) {
            $this->markTestSkipped('clients.create is not available to the fixture accountant');
        }
        $html = $response->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'tom-select.base.min.js'), 'Tom Select script pushed exactly once');
        $this->assertSame(1, substr_count($html, 'tom-select.bootstrap5.min.css'));
        $this->assertStringNotContainsString('assets/libs/tom-select', $html, 'the old non-existent path is not referenced');
        $this->assertStringNotContainsString('apexcharts', $html);
        $this->assertLessThan(strpos($html, 'new TomSelect'), strpos($html, 'tom-select.base.min.js'), 'library before its initialiser');
    }

    public function test_bank_reconciliation_detail_shows_its_own_statement_lines_without_a_period_filter(): void
    {
        // A February reconciliation viewed later (the suite runs after February 2026): the register's default
        // "this month" filter must not hide its lines.
        $this->postJournal('2026-02-05', [['bank', '200.0000', '0'], ['capital', '0', '200.0000']], 'DEP-200');
        $this->as('acc')->post(route('accounting.bank-reconciliations.store'), [
            'bank_account_id' => $this->bankAccount, 'period_start' => '2026-02-01', 'period_end' => '2026-02-28',
            'statement_opening' => '0.0000', 'statement_closing' => '200.0000', 'source_evidence' => 'February statement (fixture)',
            'statement_lines' => "date,description,reference,debit,credit,type\n2026-02-06,Cash deposit,DEP-200,,200.0000,transaction\n",
        ])->assertSessionHasNoErrors();
        $id = $this->lastId('acc_bank_reconciliations');

        $html = $this->as('acc')->get(route('accounting.bank-reconciliations.show', $id))->assertOk()->getContent();
        $this->assertStringContainsString('Cash deposit', $html);
        $this->assertStringNotContainsString('No statement lines.', $html);
        $this->assertStringContainsString('msp-stack', $html, 'lines keep every column on small screens');
        $this->assertMatchesRegularExpression('#<span class="msp-ccy">TZS</span>200\.0000#', $html);
        // An explicit period filter is still honoured.
        $this->as('acc')->get(route('accounting.bank-reconciliations.show', [$id, 'period' => 'this_month']))->assertOk()->assertSee('No statement lines.');
    }

    public function test_refund_form_errors_are_linked_to_their_fields_and_pending_hints_are_present(): void
    {
        $this->allow($this->u['acc'], 'payments.refunds.create', $this->t->branch_id);
        $html = $this->as('acc')->get(route('payments.refunds.create'))->assertOk()->getContent();
        $this->assertStringContainsString('data-pending-label="Submitting refund for approval…"', $html);
        $this->assertStringContainsString('data-msp-check-url="'.route('payments.refunds.index').'"', $html);

        $this->as('acc')->from(route('payments.refunds.create'))
            ->post(route('payments.refunds.store'), ['payment_transaction_id' => 0, 'amount' => '1.123456', 'reason' => 'Customer was charged twice.'])
            ->assertSessionHasErrors('amount');
        $html = $this->as('acc')->from(route('payments.refunds.create'))->followingRedirects()
            ->post(route('payments.refunds.store'), ['payment_transaction_id' => 0, 'amount' => '1.123456', 'reason' => 'Customer was charged twice.'])
            ->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<input[^>]*\bid="amount"[^>]*>#', $html, $input));
        $this->assertMatchesRegularExpression('#aria-describedby="amount-hint\s+amount-error\s*"#', $input[0]);
        $this->assertStringContainsString('aria-invalid="true"', $input[0]);
        $this->assertStringContainsString('id="amount-error"', $html);
    }

    public function test_money_display_is_exact_and_rounds_on_digits(): void
    {
        $this->assertSame('1,234,567.8950', Money::parts('1234567.8950')['text']);
        $this->assertSame('1,234,567.90', Money::parts('1234567.8950', 2)['text']);
        $this->assertSame('1,000.00', Money::parts('999.995', 2)['text']);
        $this->assertSame('-1,000.00', Money::parts('-999.995', 2)['text']);
        $this->assertSame('0.00', Money::parts('-0.0040', 2)['text'], 'no negative zero');
        $this->assertFalse(Money::parts('-0.0040', 2)['negative']);
        $this->assertSame('-50.0000', Money::parts('-50.0000')['text']);
        $this->assertTrue(Money::parts('-50.0000')['negative']);
        $this->assertSame('—', Money::parts(null)['text']);
        $this->assertSame('9,007,199,254,740,993.0001', Money::parts('9007199254740993.0001')['text'], 'beyond float precision');
        $this->assertSame('<span class="msp-money"><span class="msp-ccy">TZS</span>1,000.00</span>', (string) Money::html('1000', 'TZS', 2));
        $this->assertSame('<span class="msp-money">—</span>', (string) Money::html(null, 'TZS'));
    }
}
