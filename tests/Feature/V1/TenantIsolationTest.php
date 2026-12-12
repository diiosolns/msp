<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Http\Middleware\ResolveTenant;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8: cross-tenant isolation through the real HTTP entry points (replaces the incomplete placeholder
 * tests/Feature/TenantIsolationTest.php).
 *
 * Institution P5 (two branches) gets loans, savings, payments, journals and both reconciliations through its screens.
 * Institution P5X also has two branches; its owner holds every tenant permission inside P5X. That owner then calls
 * every tenant route (GET and state-changing) that takes a record id, with P5's ids in the URL. Each call must be
 * refused (403 or 404) and, for state-changing calls, every table must be byte-for-byte unchanged.
 */
final class TenantIsolationTest extends MariaDbTestCase
{
    use Phase7Fixtures;
    use RouteSweep;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_another_institution_cannot_read_or_change_records_by_id(): void
    {
        $this->bootPhase7();
        $this->buildRecords();
        $victim = $this->t->id;
        $outsider = $this->other->owner;
        DB::table('branch_offices')->insert(['tenant_id' => $this->other->id, 'code' => 'P5X-B2', 'name' => 'P5X Branch Two',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->openYear($this->other->id);
        $tables = array_map(fn ($r) => array_values((array) $r)[0], DB::select('SHOW TABLES'));
        foreach (array_unique(self::contextTables()) as $table) {
            if ($table !== 'sys_users' && DB::table($table)->where('tenant_id', $victim)->doesntExist()) {
                $this->syntheticRow($table, $victim);
            }
        }
        $this->withoutMiddleware(ThrottleRequests::class);

        // Sanity: the outsider is a working owner of its own institution.
        $this->asMember($outsider, $this->other->id)->get(route('tenant.dashboard'))->assertOk();

        $refused = 0;
        $skipped = [];
        $leaks = [];
        $validatedFirst = [];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (!in_array(ResolveTenant::class, app("router")->gatherRouteMiddleware($route), true) || !str_contains($route->uri(), '{')) {
                continue;
            }
            $path = $this->victimPath($route, $victim, $tables, $missing);
            if ($path === null) {
                $skipped[] = $route->getName() . ' (' . implode(', ', $missing) . ')';
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $before = $method === 'GET' ? null : $this->fingerprint($tables);
                // First with an empty body; while the request is only refused by validation, fill in what the
                // validator asked for (values from the targeted P5 record, else plausible defaults) and send again,
                // so the call reaches the record lookup instead of stopping at a missing field.
                $payload = ['_token' => 'x'];
                $record = $this->targetRow($route, $path);
                for ($round = 0; $round < 6; $round++) {
                    $response = $this->asMember($outsider, $this->other->id)->call($method, '/' . $path, $payload);
                    // V1-D96: the empty first request is already refused; validation never runs for a foreign id.
                    if ($round === 0 && !in_array($response->getStatusCode(), [403, 404], true)) {
                        $validatedFirst[] = "{$method} /{$path} ({$route->getName()}) → {$response->getStatusCode()}";
                    }
                    $missingFields = $response->getStatusCode() === 302 ? $this->validationKeys() : [];
                    $next = $payload;
                    foreach ($missingFields as $field) {
                        $next[$field] = $this->plausible($field, $record, $round, $payload[$field] ?? null);
                    }
                    if ($missingFields === [] || $next === $payload) {
                        break; // accepted, refused, or nothing left to try
                    }
                    $payload = $next;
                }
                $status = $response->getStatusCode();
                $changed = $before === null ? [] : array_keys(array_diff_assoc($this->fingerprint($tables), $before));
                if (!in_array($status, [403, 404], true) || $changed !== []) {
                    $leaks[] = "{$method} /{$path} ({$route->getName()}) → {$status}" . ($changed ? ' changed ' . implode(',', $changed) : '')
                        . ($status === 302 ? ' still invalid: ' . implode(',', $this->validationKeys()) : '');
                } else {
                    $refused++;
                }
            }
        }

        fwrite(STDERR, "\nTenantIsolation: {$refused} cross-tenant calls refused; " . count($skipped) . " routes without a P5 record to aim at\n  " . implode("\n  ", $skipped) . "\n");
        $this->assertSame([], $leaks, "Cross-tenant calls that were not refused:\n" . implode("\n", $leaks));
        $this->assertSame([], $validatedFirst, "Cross-tenant calls answered before the record check (V1-D96):\n" . implode("\n", $validatedFirst));
        $this->assertGreaterThanOrEqual(210, $refused, 'The sweep reached too few routes to count as coverage.');
    }

    public function test_a_member_cannot_switch_into_an_institution_it_does_not_belong_to(): void
    {
        $this->bootPhase7();
        $outsider = $this->other->owner;
        $client = $this->eligibleClient(['client_number' => 'ISO-SECRET-1']);

        // A forged session pointing at P5 never yields P5 data: ResolveTenant re-checks membership on every request.
        $forged = $this->actingAs($outsider)->withSession(['active_tenant_id' => $this->t->id])->get(route('clients.index'));
        $this->assertNotSame(500, $forged->getStatusCode());
        $this->assertStringNotContainsString('ISO-SECRET-1', (string) $forged->getContent());
        $this->assertStringNotContainsString('ISO-SECRET-1',
            (string) $this->actingAs($outsider)->withSession(['active_tenant_id' => $this->t->id])->get(route('clients.show', $client))->getContent());

        // The institution picker refuses an institution the user is not an active member of.
        $this->asMember($outsider, $this->other->id)->post(route('tenant.select.store'), ['tenant_id' => $this->t->id])
            ->assertSessionHasErrors('tenant_id');
        $this->assertSame($this->other->id, session('active_tenant_id'));
    }

    private function buildRecords(): void
    {
        [, $loan] = $this->approvedLoan('300000', 3);
        $this->disburse($loan);
        $this->travelTo6('2026-03-05 10:00:00');
        $this->receipt($loan, '110000.0000', 'RCPT-ISO-1');
        $this->travelTo6('2026-03-06 09:00:00');
        $account = $this->approvedSavings();
        $this->savingsMove('deposit', $account, '250000.0000', 'SDEP-ISO-1');
        $this->as('saver')->post(route('savings.holds.store'), ['savings_account_id' => $account, 'amount' => '15000', 'reason' => 'Guarantee',
            'expires_at' => '2027-06-30 00:00'])->assertSessionHasNoErrors();
        $this->completedPayment('100.0000', 'TP-ISO', '2026-03-01 08:00:00');
        $this->prepareProvider('acc', $this->statement([['ref' => 'TP-ISO', 'time' => '2026-03-01 11:00:00', 'gross' => '100.0000']]))
            ->assertSessionHasNoErrors();
        $this->postJournal('2026-03-02', [['bank', '1000.0000', '0'], ['capital', '0', '1000.0000']], 'CAP-ISO');
        $this->as('acc')->post(route('accounting.bank-reconciliations.store'), [
            'bank_account_id' => $this->bankAccount, 'period_start' => '2026-03-01', 'period_end' => '2026-03-31',
            'statement_opening' => '0.0000', 'statement_closing' => '1000.0000', 'source_evidence' => 'March statement (test)',
            'statement_lines' => "date,description,reference,debit,credit,type\n2026-03-02,Capital,CAP-ISO,,1000.0000,transaction\n",
        ])->assertSessionHasNoErrors();
    }

}
