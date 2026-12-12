<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Console\Commands\V1SeedResidue;
use App\Http\Controllers\Concerns\ScopedRecords;
use App\Support\TenantContext;
use App\Support\Ui\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Phase 9: register defects closed in this phase (docs/V1_WORKFLOW_MATRIX.md). */
final class Phase9RegressionTest extends MariaDbTestCase
{
    use Phase7Fixtures;

    /** V1‑D24/D47: residue is listed by default; --apply only switches flags off, is audited and reversible. */
    public function test_seed_residue_is_listed_deactivated_audited_and_reverted(): void
    {
        $this->bootPhase7();
        $product = $this->product();
        $base = ['tenant_id' => $this->t->id, 'loan_product_id' => $product, 'amount' => '100000.0000', 'percentage' => '10.00000000',
            'is_refundable' => 1, 'active' => 1, 'created_at' => null, 'updated_at' => null];
        $residueFee = DB::table('loan_product_fees')->insertGetId($base + ['fee_code' => 'LOAN_P-0001', 'name' => 'Name 1',
            'calculation_method' => 'cash', 'charge_event' => 'Charge Event 1']);
        // An institution's own row without timestamps is never touched.
        $ownFee = DB::table('loan_product_fees')->insertGetId($base + ['fee_code' => 'LN=003', 'name' => 'SME fee',
            'calculation_method' => 'fixed', 'charge_event' => 'disbursement']);
        $residueKyc = DB::table('tenant_kyc_requirements')->insertGetId(['tenant_id' => $this->t->id, 'document_type' => 'Document Type 1',
            'is_required' => 1, 'validation_rules' => '{"seeded":true,"scenario":1}', 'expiry_required' => 1]);
        $ownKyc = DB::table('tenant_kyc_requirements')->insertGetId(['tenant_id' => $this->t->id, 'document_type' => 'NIDA',
            'is_required' => 1, 'validation_rules' => '[]', 'expiry_required' => 0]);
        $countFees = DB::table('loan_product_fees')->count();

        $this->artisan('v1:seed-residue')->assertSuccessful();
        $this->assertSame(1, (int) DB::table('loan_product_fees')->where('id', $residueFee)->value('active'), 'Listing changes nothing.');
        $this->assertSame(0, DB::table('audit_logs')->where('action', V1SeedResidue::ACTION)->count());

        $this->artisan('v1:seed-residue', ['--apply' => true])->assertSuccessful();
        $this->assertSame(0, (int) DB::table('loan_product_fees')->where('id', $residueFee)->value('active'));
        $this->assertSame(0, (int) DB::table('tenant_kyc_requirements')->where('id', $residueKyc)->value('is_required'));
        $this->assertSame(1, (int) DB::table('loan_product_fees')->where('id', $ownFee)->value('active'));
        $this->assertSame(1, (int) DB::table('tenant_kyc_requirements')->where('id', $ownKyc)->value('is_required'));
        $this->assertSame($countFees, DB::table('loan_product_fees')->count(), 'Nothing is deleted.');
        $this->assertSame('LOAN_P-0001', DB::table('loan_product_fees')->where('id', $residueFee)->value('fee_code'));
        $audit = DB::table('audit_logs')->where('action', V1SeedResidue::ACTION)->orderBy('id')->get();
        $this->assertCount(2, $audit);
        $this->assertSame([(int) $this->t->id], $audit->pluck('tenant_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $this->assertSame('{"active":1}', $audit[0]->before_values);

        // Idempotent: a second apply changes nothing more.
        $this->artisan('v1:seed-residue', ['--apply' => true])->assertSuccessful();
        $this->assertSame(2, DB::table('audit_logs')->where('action', V1SeedResidue::ACTION)->count());

        // A row someone re-enabled by hand is not reverted over; the other one is restored.
        DB::table('tenant_kyc_requirements')->where('id', $residueKyc)->update(['is_required' => 1, 'updated_at' => now()]);
        $this->artisan('v1:seed-residue', ['--revert' => true])->assertSuccessful();
        $this->assertSame(1, (int) DB::table('loan_product_fees')->where('id', $residueFee)->value('active'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', V1SeedResidue::REVERT_ACTION)->count());

        // Financial rows with legacy statuses are reported, never changed.
        $report = app(V1SeedResidue::class)->reportOnly();
        foreach ($report as $r) {
            $this->assertNotContains($r['table'], ['loan_product_fees', 'tenant_kyc_requirements']);
        }
    }

    /** V1‑D29: amounts are formatted from their decimal strings, without float rounding. */
    public function test_money_text_is_exact(): void
    {
        $this->assertSame('100,000,000,000,000.00', Money::text('99999999999999.9950', 2));
        $this->assertSame('99,999,999,999,999.99', Money::text('99999999999999.9949', 2));
        $this->assertSame('0.10', Money::text('0.1000', 2));
        $this->assertSame('-1,234.57', Money::text('-1234.5678', 2));
        $this->assertSame('0', Money::text(null, 0));

        $casts = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (preg_match('/number_format\(\s*\(float\)/', $file->getContents())) {
                $casts[] = $file->getRelativePathname();
            }
        }
        $this->assertSame([], $casts, 'Views format money with Money::text, not (float) number_format.');
    }

    /** V1‑D12/D95: every literal route name a view refers to exists. */
    public function test_views_only_reference_existing_routes(): void
    {
        $missing = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all("/route\\(\\s*'([a-z0-9_.\\-]+)'/i", $file->getContents(), $m);
            foreach ($m[1] as $name) {
                if (!Route::has($name) && !str_ends_with($name, '.')) {
                    $missing[] = $file->getRelativePathname().': '.$name;
                }
            }
        }
        $this->assertSame([], $missing);
    }

    /** V1‑D13: ScopedRecords reads the tenant ResolveTenant established and still requires an active membership. */
    public function test_scoped_records_use_the_resolved_tenant(): void
    {
        $this->bootPhase7();
        $probe = new class {
            use ScopedRecords;

            public function id(Request $r): int
            {
                return $this->tenantId($r);
            }
        };
        $request = Request::create('/');
        $request->setUserResolver(fn () => $this->u['owner']);
        app(TenantContext::class)->set($this->t->id);
        $this->assertSame((int) $this->t->id, $probe->id($request));

        $request->setUserResolver(fn () => $this->u['outsider']);
        try {
            $probe->id($request);
            $this->fail('A non-member must be refused.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        } finally {
            app(TenantContext::class)->clear();
        }
    }

    /** V1‑D97: each numeric throttle counts on its own key, so one form's attempts never use up another's. */
    public function test_numeric_throttles_do_not_share_a_counter(): void
    {
        $prefixes = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $m) {
                if (is_string($m) && preg_match('/^throttle:\d+,\d+(?:,(.*))?$/', $m, $x)) {
                    $this->assertNotEmpty($x[1] ?? '', $route->uri().' uses a numeric throttle without its own key prefix.');
                    $prefixes[$x[1]][] = implode('|', $route->methods()).' '.$route->uri();
                }
            }
        }
        $this->assertNotEmpty($prefixes);
        $this->assertSame([], array_filter($prefixes, fn ($uris) => count($uris) > 1), 'A throttle prefix is shared.');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'nobody@example.org', 'password' => 'wrong-password'])->assertStatus(302);
        }
        $this->post('/login', ['email' => 'nobody@example.org', 'password' => 'wrong-password'])->assertStatus(429);
        $this->post('/forgot-password', ['email' => 'nobody@example.org'])->assertStatus(302);
    }

    /** V1‑D96: an unknown, foreign or malformed record id is not found before any validation runs. */
    public function test_record_ids_are_checked_before_validation(): void
    {
        $this->bootPhase7();
        $foreign = DB::table('loan_products')->insertGetId([
            'tenant_id' => $this->other->id, 'code' => 'PFOREIGN', 'name' => 'Other', 'currency_code' => 'TZS',
            'min_principal' => '1.0000', 'max_principal' => '2.0000', 'min_term' => 1, 'max_term' => 2, 'term_unit' => 'month',
            'interest_method' => 'flat', 'annual_interest_rate' => '1.00000000', 'repayment_frequency' => 'monthly',
            'requires_guarantor' => 0, 'requires_collateral' => 0, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $own = $this->product();

        $this->asMember($this->u['owner'], $this->t->id)->get('/loans/products/'.$own)->assertOk();
        $this->asMember($this->u['owner'], $this->t->id)->get('/loans/products/'.$foreign)->assertNotFound();
        $this->asMember($this->u['owner'], $this->t->id)->get('/loans/products/abc')->assertNotFound();
        $this->asMember($this->u['owner'], $this->t->id)->put('/loans/products/'.$foreign, [])->assertNotFound();
        $this->asMember($this->u['owner'], $this->t->id)->put('/loans/products/999999999', [])->assertNotFound();
    }
}
