<?php

declare(strict_types=1);

namespace App\Services\Scheduling;

use App\Models\User;
use App\Support\TenantContext;
use App\Support\TenantPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Runs an institution-scoped scheduled task (Phase 8, decisions D‑28/D‑35).
 *
 * No system account and no blanket privilege: each institution opts in per task (setting `scheduler.<task>`) and
 * names the staff member the task runs as (`scheduler.run_as_user_id`). The task then goes through the same
 * services, permission codes, branch scope and audit trail as the screen's button pressed by that user. An
 * institution without both settings, inactive, or whose run-as user is no longer an active member is skipped and
 * the reason recorded.
 *
 * Every run writes a row to sys_scheduled_task_runs. A row of the same task and institution still "running" when
 * the next run starts was left by a killed process: it is marked "interrupted" (the work itself is idempotent).
 */
final class TenantTaskRunner
{
    public const TASKS = [
        'loans_overdue' => 'Refresh days past due and delinquency status',
        'loan_penalties' => 'Assess late-payment penalties under the product rule',
        'savings_accrual' => 'Accrue daily savings interest through yesterday',
    ];

    /**
     * @param  callable(int $tenantId, User $user): array  $work  returns a JSON-safe summary
     * @return list<array{tenant_id:int,status:string,message:?string,summary:?array}>
     */
    public function run(string $task, callable $work, ?int $onlyTenant = null): array
    {
        abort_unless(array_key_exists($task, self::TASKS), 500, "Unknown scheduled task {$task}");
        $results = [];
        $tenants = DB::table('tenant_institutions')->when($onlyTenant, fn ($q) => $q->where('id', $onlyTenant))
            ->orderBy('id')->get(['id', 'status']);
        foreach ($tenants as $tenant) {
            $tenantId = (int) $tenant->id;
            if (!filter_var(TenantPolicy::get($tenantId, 'scheduler.' . $task), FILTER_VALIDATE_BOOLEAN)) {
                continue; // not opted in: nothing recorded, nothing to report
            }
            $this->markInterrupted($task, $tenantId);
            $userId = (int) TenantPolicy::get($tenantId, 'scheduler.run_as_user_id');
            $runId = $this->start($task, $tenantId, $userId ?: null);
            $skip = $this->skipReason($tenantId, (string) $tenant->status, $userId);
            if ($skip !== null) {
                $results[] = $this->finish($runId, $tenantId, 'skipped', $skip);
                continue;
            }
            $user = User::query()->find($userId);
            $previousUser = Auth::guard('web')->user();
            $context = app(TenantContext::class);
            try {
                Auth::guard('web')->setUser($user);
                $context->set($tenantId);
                $summary = $work($tenantId, $user);
                $results[] = $this->finish($runId, $tenantId, 'completed', null, $summary);
            } catch (AuthorizationException|HttpExceptionInterface $e) {
                $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 403;
                $results[] = $this->finish($runId, $tenantId, 'skipped',
                    "Run-as user #{$userId} may not perform this task (HTTP {$status}): grant the permission or choose another user.");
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

    private function skipReason(int $tenantId, string $tenantStatus, int $userId): ?string
    {
        if ($tenantStatus !== 'active') {
            return "Institution status is {$tenantStatus}.";
        }
        if ($userId <= 0) {
            return 'No run-as user configured (setting scheduler.run_as_user_id).';
        }
        $user = DB::table('sys_users')->where('id', $userId)->first(['status']);
        $member = DB::table('tenant_users')->where('tenant_id', $tenantId)->where('user_id', $userId)->first(['status']);
        if (!$user || $user->status !== 'active' || !$member || $member->status !== 'active') {
            return "Run-as user #{$userId} is not an active member of this institution.";
        }
        return null;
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
