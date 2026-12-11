<?php
namespace App\Services\Tenants;

use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class TenantManagementAccess
{
    public function __construct(private readonly TenantAccess $access) {}

    public function id(): int
    {
        $id = $this->access->id();
        abort_unless(is_numeric($id) && (int) $id > 0, 403, 'Tenant context required.');
        return (int) $id;
    }

    public function view(string $area): void
    {
        abort_unless($this->can($area, 'view'), 403);
    }

    /** @param 'create'|'update' $action */
    public function manage(string $area, string $action = 'update'): void
    {
        abort_unless($this->can($area, $action), 403);
    }

    /** $action: 'view' | 'create' | 'update'; bool kept for older callers (true = update). */
    public function can(string $area, bool|string $action = 'view'): bool
    {
        $action = $action === true ? 'update' : ($action === false ? 'view' : $action);
        $permission = config('tenant_management.permissions.' . $area . '.' . $action);
        return is_string($permission) && $permission !== '' && $this->access->canManage($permission);
    }

    public function audit(string $action, string $table, int $id, array $before = [], array $after = []): void
    {
        $this->access->record($action, $table, $id, $before, $after);
    }

    public function transactional(array $tables): void
    {
        if (!\App\Support\Database\MySqlFamily::is()) return;
        foreach (array_unique($tables) as $table) {
            $engine = DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', $table)->value('ENGINE');
            if (strtolower((string) $engine) !== 'innodb') {
                throw new RuntimeException("Convert {$table} to InnoDB before modifying institution settings.");
            }
        }
    }

    public static function routeId(string|int $raw): int
    {
        abort_unless(ctype_digit((string) $raw) && (int) $raw > 0, 404);
        return (int) $raw;
    }
}
