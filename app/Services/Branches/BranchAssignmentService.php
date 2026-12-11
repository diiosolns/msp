<?php

namespace App\Services\Branches;

use App\Models\Access\BranchOffice;
use App\Models\Access\BranchUserAssignment;
use App\Support\TenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class BranchAssignmentService
{
    public function __construct(private readonly TenantAccess $access) {}

    public function tenantId(): int { return $this->access->id(); }

    public function canManage(): bool { return $this->access->canManage('branches.assignments.manage'); }

    public function authorizeView(): void
    {
        abort_unless($this->canManage() || $this->access->canManage('branches.assignments.view'), 403);
    }

    public function authorizeWrite(): void { $this->access->manage('branches.assignments.manage'); }

    public function find(int $id): BranchUserAssignment
    {
        return BranchUserAssignment::query()->where('tenant_id', $this->tenantId())
            ->with(['branch', 'user'])->findOrFail($id);
    }

    public function branches()
    {
        return BranchOffice::query()->where('tenant_id', $this->tenantId())
            ->orderBy('name')->get(['id','code','name','status']);
    }

    public function users()
    {
        return DB::table('tenant_users as tu')->join('sys_users as u', 'u.id', '=', 'tu.user_id')
            ->where('tu.tenant_id', $this->tenantId())->where('tu.status', 'active')
            ->where('u.status', 'active')
            ->orderBy('u.name')->select('u.id','u.name','u.email')->distinct()->get();
    }

    public function list(Request $request): array
    {
        $filters = $request->validate([
            'q' => ['nullable','string','max:120'],
            'branch_id' => ['nullable','integer','min:1'],
            'user_id' => ['nullable','integer','min:1'],
            'state' => ['nullable','in:all,active,ended,primary'],
            'period' => ['nullable','in:all,today,yesterday,this_week,last_week,this_month,last_month,last_7_days,last_30_days,custom'],
            'from' => ['nullable','date_format:Y-m-d'],
            'to' => ['nullable','date_format:Y-m-d'],
            'per_page' => ['nullable','in:10,25,50,100'],
        ]);
        $period = $filters['period'] ?? 'all';
        $today = CarbonImmutable::today();
        [$from,$to] = match($period) {
            'today' => [$today,$today],
            'yesterday' => [$today->subDay(),$today->subDay()],
            'this_week' => [$today->startOfWeek(),$today->endOfWeek()],
            'last_week' => [$today->subWeek()->startOfWeek(),$today->subWeek()->endOfWeek()],
            'this_month' => [$today->startOfMonth(),$today->endOfMonth()],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(),$today->subMonthNoOverflow()->endOfMonth()],
            'last_7_days' => [$today->subDays(6),$today],
            'last_30_days' => [$today->subDays(29),$today],
            'custom' => [isset($filters['from']) ? CarbonImmutable::parse($filters['from']) : null,
                         isset($filters['to']) ? CarbonImmutable::parse($filters['to']) : null],
            default => [null,null],
        };
        if ($period === 'custom' && !$from && !$to) {
            throw ValidationException::withMessages(['from' => 'Select at least one date.']);
        }
        if ($from && $to && $from->gt($to)) {
            throw ValidationException::withMessages(['to' => 'End date must be on or after start date.']);
        }

        $query = BranchUserAssignment::query()->where('tenant_id', $this->tenantId())
            ->with(['branch','user']);
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $query->where(function (Builder $query) use ($q) {
                $query->whereHas('user', fn (Builder $u) => $u->where('name','like','%'.$q.'%')->orWhere('email','like','%'.$q.'%'))
                    ->orWhereHas('branch', fn (Builder $b) => $b->where('name','like','%'.$q.'%')->orWhere('code','like','%'.$q.'%'));
            });
        }
        if (!empty($filters['branch_id'])) $query->where('branch_id', (int) $filters['branch_id']);
        if (!empty($filters['user_id'])) $query->where('user_id', (int) $filters['user_id']);
        switch ($filters['state'] ?? 'all') {
            case 'active': $query->whereNull('ended_at'); break;
            case 'ended': $query->whereNotNull('ended_at'); break;
            case 'primary': $query->whereNull('ended_at')->where('is_primary',true); break;
        }
        if ($from) $query->whereDate('assigned_at','>=',$from->toDateString());
        if ($to) $query->whereDate('assigned_at','<=',$to->toDateString());
        return [
            'assignments' => $query->orderByDesc('assigned_at')->orderByDesc('id')
                ->paginate((int)($filters['per_page'] ?? 25))->withQueryString(),
            'filters' => array_merge(['state'=>'all','period'=>'all','per_page'=>25],$filters),
        ];
    }

    private function requireTransactions(): void
    {
        // Locking and rollback are essential for one-primary-per-user integrity.
        if (!\App\Support\Database\MySqlFamily::is()) {
            throw new RuntimeException('Branch assignment writes require a MySQL/MariaDB InnoDB database.');
        }
        foreach (['branch_user_assignments','tenant_users','branch_offices'] as $table) {
            $engine = DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA',DB::getDatabaseName())->where('TABLE_NAME',$table)->value('ENGINE');
            if (strtolower((string)$engine) !== 'innodb') {
                throw new RuntimeException("Convert {$table} to InnoDB before managing branch assignments.");
            }
        }
    }

    private function lockMember(int $userId): void
    {
        $member = DB::table('tenant_users')->where('tenant_id',$this->tenantId())
            ->where('user_id',$userId)->where('status','active')->lockForUpdate()->first();
        if (!$member) throw ValidationException::withMessages(['user_id'=>'The selected user is not an active member of this institution.']);
        if (!DB::table('sys_users')->where('id',$userId)->where('status','active')->exists()) {
            throw ValidationException::withMessages(['user_id'=>'The selected user account is not active.']);
        }
    }

    private function assertBranch(int $branchId): void
    {
        if (!BranchOffice::query()->where('tenant_id',$this->tenantId())
            ->whereKey($branchId)->where('status','active')->exists()) {
            throw ValidationException::withMessages(['branch_id'=>'Select an active branch belonging to this institution.']);
        }
    }

    private function clearPrimary(int $userId): void
    {
        BranchUserAssignment::query()->where('tenant_id',$this->tenantId())
            ->where('user_id',$userId)->whereNull('ended_at')->where('is_primary',true)
            ->update(['is_primary'=>false]);
    }

    private function ensurePrimary(int $userId): void
    {
        $active = BranchUserAssignment::query()->where('tenant_id',$this->tenantId())
            ->where('user_id',$userId)->whereNull('ended_at')->orderBy('assigned_at')->orderBy('id')->get();
        if ($active->isEmpty()) return;
        $chosen = $active->firstWhere('is_primary',true) ?? $active->first();
        BranchUserAssignment::query()->where('tenant_id',$this->tenantId())
            ->where('user_id',$userId)->whereNull('ended_at')
            ->where('id','!=',$chosen->id)->where('is_primary',true)->update(['is_primary'=>false]);
        if (!$chosen->is_primary) $chosen->update(['is_primary'=>true]);
    }

    public function assign(array $data): BranchUserAssignment
    {
        $this->authorizeWrite();
        $this->requireTransactions();
        return DB::transaction(function () use ($data) {
            $userId = (int)$data['user_id'];
            $branchId = (int)$data['branch_id'];
            $this->lockMember($userId);
            $this->assertBranch($branchId);
            $existing = BranchUserAssignment::query()->where('tenant_id',$this->tenantId())
                ->where('user_id',$userId)->where('branch_id',$branchId)
                ->whereNull('ended_at')->first();
            if ($existing) throw ValidationException::withMessages(['branch_id'=>'This user already has an active assignment to the selected branch.']);
            $hasActive = BranchUserAssignment::query()->where('tenant_id',$this->tenantId())
                ->where('user_id',$userId)->whereNull('ended_at')->exists();
            $primary = !$hasActive || (bool)($data['is_primary'] ?? false);
            if ($primary) $this->clearPrimary($userId);
            $assignment = BranchUserAssignment::query()->create([
                'tenant_id'=>$this->tenantId(), 'user_id'=>$userId, 'branch_id'=>$branchId,
                'is_primary'=>$primary, 'assigned_at'=>now(), 'ended_at'=>null,
            ]);
            $this->ensurePrimary($userId);
            $this->access->record('branch_assignment.created','branch_user_assignments',$assignment->id,null,$assignment->getAttributes());
            return $assignment;
        }, 3);
    }

    public function updatePrimary(BranchUserAssignment $assignment, bool $primary): BranchUserAssignment
    {
        $this->authorizeWrite();
        $this->requireTransactions();
        return DB::transaction(function () use ($assignment,$primary) {
            $this->lockMember((int)$assignment->user_id);
            $assignment = BranchUserAssignment::query()->where('tenant_id',$this->tenantId())
                ->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            if ($assignment->ended_at) throw ValidationException::withMessages(['is_primary'=>'An ended assignment cannot be changed.']);
            $before = $assignment->getAttributes();
            if ($primary) {
                $this->clearPrimary((int)$assignment->user_id);
                $assignment->update(['is_primary'=>true]);
            } else {
                $others = BranchUserAssignment::query()->where('tenant_id',$this->tenantId())
                    ->where('user_id',$assignment->user_id)->whereNull('ended_at')
                    ->where('id','!=',$assignment->id)->orderBy('assigned_at')->orderBy('id')->first();
                if (!$others) throw ValidationException::withMessages(['is_primary'=>'The only active assignment must remain primary.']);
                $this->clearPrimary((int)$assignment->user_id);
                $others->update(['is_primary'=>true]);
            }
            $assignment->refresh();
            $this->ensurePrimary((int)$assignment->user_id);
            $this->access->record('branch_assignment.primary_changed','branch_user_assignments',$assignment->id,$before,$assignment->getAttributes());
            return $assignment;
        },3);
    }

    public function end(BranchUserAssignment $assignment): void
    {
        $this->authorizeWrite();
        $this->requireTransactions();
        DB::transaction(function () use ($assignment) {
            $this->lockMember((int)$assignment->user_id);
            $assignment = BranchUserAssignment::query()->where('tenant_id',$this->tenantId())
                ->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            if ($assignment->ended_at) throw ValidationException::withMessages(['assignment'=>'This assignment has already ended.']);
            $before = $assignment->getAttributes();
            $assignment->update(['ended_at'=>now(),'is_primary'=>false]);
            $this->ensurePrimary((int)$assignment->user_id);
            $this->access->record('branch_assignment.ended','branch_user_assignments',$assignment->id,$before,$assignment->getAttributes());
        },3);
    }
}
