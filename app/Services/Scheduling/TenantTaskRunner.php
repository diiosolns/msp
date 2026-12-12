<?php

declare(strict_types=1);

namespace App\Services\Scheduling;

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Runs an institution-scoped scheduled task (Phase 8; decision D-41 decided in Phase 9C).
 *
 * Every task runs for every active institution, under the system identity (SystemIdentity): no opt-in setting and
 * no named staff member. For the institution being processed the identity holds only the codes the task needs
 * (CODES), in every branch, through the same services, checks and audit trail as the screen buttons; the audit
 * trail names "System (scheduled tasks)". Pending, suspended, rejected and inactive institutions are skipped and
 * the reason recorded. A failure in one institution never stops the others.
 *
 * Every run writes a row to sys_scheduled_task_runs (run_as_user_id = the system identity). A row of the same task
 * and institution still "running" when the next run starts was left by a killed process: it is marked
 * "interrupted" (the work itself is idempotent).
 */
final class TenantTaskRunner
{
    public const TASKS = [
        'loans_overdue' => 'Refresh days past due and delinquency status',
        'loan_penalties' => 'Assess late-payment penalties under the product rule',
        'savings_accrual' => 'Accrue daily savings interest through yesterday',
    ];

    /** The only codes the system identity holds while running each task. */
    public const CODES = [
        'loans_overdue' => ['loans.collections.manage'],
        'loan_penalties' => ['loans.penalties.assess'],
        'savings_accrual' => ['savings.interest.post'],
    ];

    /**
     * @param  callable(int $tenantId, User $user): array  $work  returns a JSON-safe summary
     * @return list<array{tenant_id:int,status:string,message:?string,summary:?array}>
     */
    public function run(string $task, callable $work, ?int $onlyTenant = null): array
    {
        abort_unless(array_key_exists($task, self::TASKS), 500, "Unknown scheduled task {$task}");
        $results = [];
        $systemId = SystemIdentity::userId();
        $system = User::query()->findOrFail($systemId);
        $tenants = DB::table('tenant_institutions')->when($onlyTenant, fn ($q) => $q->where('id', $onlyTenant))
            ->orderBy('id')->get(['id', 'status']);
        foreach ($tenants as $tenant) {
            $tenantId = (int) $tenant->id;
            $this->markInterrupted($task, $tenantId);
            $runId = $this->start($task, $tenantId, $systemId);
            if ((string) $tenant->status !== 'active') {
                $results[] = $this->finish($runId, $tenantId, 'skipped', "Institution status is {$tenant->status}.");
                continue;
            }
            $previousUser = Auth::guard('web')->user();
            $context = app(TenantContext::class);
            try {
                Auth::guard('web')->setUser($system);
                $context->set($tenantId);
                $summary = app(SystemIdentity::class)->within($tenantId, self::CODES[$task], fn () => $work($tenantId, $system));
                $results[] = $this->finish($runId, $tenantId, 'completed', null, $summary);
            } catch (AuthorizationException|HttpExceptionInterface $e) {
                $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 403;
                $results[] = $this->finish($runId, $tenantId, 'failed', "Refused (HTTP {$status}): " . mb_substr($e->getMessage(), 0, 900));
            } catch (ValidationException $e) {
                $results[] = $this->finish($runId, $tenantId, 'failed', mb_substr(implode(' ', collect($e->errors())->flatten()->all()), 0, 1000));
            } catch (Throwable $e) {
                report($e);
                $results[] = $this->finish($runId, $tenantId, 'failed', mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 1000));
            } finally {
                $context->clear();
                if ($previousUser) {
                    Auth::guard('web')->setUser($previousUser);
                } else {
                    Auth::guard('web')->forgetUser();
                }
            }
        }
        return $results;
    }

    private function markInterrupted(string $task, int $tenantId): void
    {
        DB::table('sys_scheduled_task_runs')->where('task', $task)->where('tenant_id', $tenantId)->where('status', 'running')
            ->update(['status' => 'interrupted', 'finished_at' => now(), 'updated_at' => now(),
                'message' => 'The process stopped before finishing; the next run continued the work.']);
    }

    private function start(string $task, int $tenantId, ?int $userId): int
    {
        return (int) DB::table('sys_scheduled_task_runs')->insertGetId([
            'task' => $task, 'tenant_id' => $tenantId, 'run_as_user_id' => $userId, 'status' => 'running',
            'started_at' => now(), 'host' => mb_substr((string) gethostname(), 0, 120), 'pid' => getmypid() ?: null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function finish(int $runId, int $tenantId, string $status, ?string $message, ?array $summary = null): array
    {
        DB::table('sys_scheduled_task_runs')->where('id', $runId)->update([
            'status' => $status, 'finished_at' => now(), 'message' => $message,
            'summary' => $summary === null ? null : json_encode($summary, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]);
        return ['tenant_id' => $tenantId, 'status' => $status, 'message' => $message, 'summary' => $summary];
    }
}
