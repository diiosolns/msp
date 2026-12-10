<?php
namespace App\Services\Platform;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlatformPlanService
{
    public function id(string|int $value): int
    {
        abort_unless(ctype_digit((string) $value) && (int) $value > 0, 404);
        return (int) $value;
    }

    public function find(string|int $value): object
    {
        $plan = DB::table('sub_plans')->where('id', $this->id($value))->first();
        abort_unless($plan, 404);
        $plan->feature_codes = $this->decodeFeatures($plan->features);
        return $plan;
    }

    public function decodeFeatures(?string $json): array
    {
        $data = json_decode($json ?: '[]', true);
        return is_array($data) && array_is_list($data)
            ? array_values(array_unique(array_filter($data, 'is_string')))
            : [];
    }

    public function paginate(array $filters): LengthAwarePaginator
    {
        $q = DB::table('sub_plans');
        if (!empty($filters['search'])) {
            $term = $filters['search'];
            $q->where(fn ($query) => $query->where('code', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%")
                ->orWhere('description', 'like', "%{$term}%"));
        }
        if (isset($filters['status'])) $q->where('is_active', $filters['status'] === 'active');
        if (!empty($filters['cycle'])) $q->where('billing_cycle', $filters['cycle']);
        return $q->orderByDesc('id')->paginate(15)->withQueryString();
    }

    public function stats(): array
    {
        return [
            'total' => DB::table('sub_plans')->count(),
            'active' => DB::table('sub_plans')->where('is_active', 1)->count(),
            'inactive' => DB::table('sub_plans')->where('is_active', 0)->count(),
        ];
    }

    public function allFeatures(): Collection
    {
        return DB::table('sys_feature_flags')->orderBy('name')->get();
    }

    public function availableFeatures(): Collection
    {
        return DB::table('sys_feature_flags')->where('enabled', 1)->orderBy('name')->get();
    }

    public function create(array $data): int
    {
        $payload = $this->payload($data);
        $id = DB::table('sub_plans')->insertGetId($payload + ['created_at' => now()]);
        Log::notice('Platform plan created', ['plan_id' => $id, 'actor_id' => auth()->id()]);
        return $id;
    }

    public function update(int $id, array $data): void
    {
        $this->find($id);
        DB::table('sub_plans')->where('id', $id)->update($this->payload($data));
        Log::notice('Platform plan updated', ['plan_id' => $id, 'actor_id' => auth()->id()]);
    }

    private function payload(array $data): array
    {
        return [
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'description' => $data['description'] ?? null,
            'price' => $data['price'],
            'currency_code' => strtoupper($data['currency_code']),
            'billing_cycle' => $data['billing_cycle'],
            'max_branches' => (int) $data['max_branches'],
            'max_users' => (int) $data['max_users'],
            'max_clients' => (int) $data['max_clients'],
            'features' => json_encode(array_values($data['features'] ?? []), JSON_THROW_ON_ERROR),
            'is_active' => (int) $data['is_active'],
            'updated_at' => now(),
        ];
    }

    public function delete(string|int $value, string $confirmCode): void
    {
        $plan = $this->find($value);
        if ($confirmCode !== $plan->code) {
            throw ValidationException::withMessages(['confirm_code' => 'Enter the exact plan code to confirm deletion.']);
        }
        // Guard known subscription schemas; adjust to your actual subscription table before allowing deletion.
        $references = ['sub_subscriptions' => 'plan_id', 'tenant_subscriptions' => 'plan_id', 'sub_tenant_subscriptions' => 'plan_id'];
        foreach ($references as $table => $column) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)
                && DB::table($table)->where($column, $plan->id)->exists()) {
                throw ValidationException::withMessages(['confirm_code' => 'This plan has subscriptions. Deactivate it instead of deleting it.']);
            }
        }
        DB::table('sub_plans')->where('id', $plan->id)->delete();
        Log::warning('Platform plan deleted', ['plan_id' => $plan->id, 'code' => $plan->code, 'actor_id' => auth()->id()]);
    }
}
