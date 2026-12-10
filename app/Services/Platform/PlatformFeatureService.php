<?php
namespace App\Services\Platform;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PlatformFeatureService
{
    public function __construct(private readonly PlatformPlanService $plans) {}

    public function id(string|int $value): int
    {
        abort_unless(ctype_digit((string) $value) && (int) $value > 0, 404);
        return (int) $value;
    }

    public function find(string|int $value): object
    {
        $feature = DB::table('sys_feature_flags')->where('id', $this->id($value))->first();
        abort_unless($feature, 404);
        return $feature;
    }

    public function paginate(array $filters): LengthAwarePaginator
    {
        $q = DB::table('sys_feature_flags');
        if (!empty($filters['search'])) {
            $term = $filters['search'];
            $q->where(fn ($query) => $query->where('code', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%"));
        }
        if (isset($filters['status'])) $q->where('enabled', $filters['status'] === 'enabled');
        return $q->orderBy('name')->paginate(15)->withQueryString();
    }

    public function stats(): array
    {
        return [
            'total' => DB::table('sys_feature_flags')->count(),
            'enabled' => DB::table('sys_feature_flags')->where('enabled', 1)->count(),
            'disabled' => DB::table('sys_feature_flags')->where('enabled', 0)->count(),
        ];
    }

    public function create(array $data): int
    {
        $id = DB::table('sys_feature_flags')->insertGetId($this->payload($data) + ['created_at' => now()]);
        Log::notice('Platform feature created', ['feature_id' => $id, 'actor_id' => auth()->id()]);
        return $id;
    }

    public function update(int $id, array $data): void
    {
        $feature = $this->find($id);
        $code = strtoupper(trim($data['code']));
        if ($feature->code !== $code && $this->plansUsing($id)->isNotEmpty()) {
            throw ValidationException::withMessages(['code' => 'Feature code is used by plans and cannot be renamed.']);
        }
        DB::table('sys_feature_flags')->where('id', $id)->update($this->payload($data));
        Log::notice('Platform feature updated', ['feature_id' => $id, 'actor_id' => auth()->id()]);
    }

    private function payload(array $data): array
    {
        return [
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'enabled' => (int) $data['enabled'],
            'configuration' => filled($data['configuration'] ?? null)
                ? json_encode(json_decode($data['configuration'], true, 512, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR)
                : null,
            'updated_at' => now(),
        ];
    }

    public function plansUsing(string|int $value): \Illuminate\Support\Collection
    {
        $feature = $this->find($value);
        // Plan JSON is a list of feature codes; exact membership is checked in PHP.
        return DB::table('sub_plans')->select('id', 'code', 'name', 'features')
            ->get()->filter(fn ($plan) => in_array($feature->code, $this->plans->decodeFeatures($plan->features), true))->values();
    }

    public function delete(string|int $value, string $confirmCode): void
    {
        $feature = $this->find($value);
        if ($confirmCode !== $feature->code) {
            throw ValidationException::withMessages(['confirm_code' => 'Enter the exact feature code to confirm deletion.']);
        }
        if ($this->plansUsing($feature->id)->isNotEmpty()) {
            throw ValidationException::withMessages(['confirm_code' => 'Feature is referenced by subscription plans. Disable it instead.']);
        }
        DB::table('sys_feature_flags')->where('id', $feature->id)->delete();
        Log::warning('Platform feature deleted', ['feature_id' => $feature->id, 'code' => $feature->code, 'actor_id' => auth()->id()]);
    }
}
