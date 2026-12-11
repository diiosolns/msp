<?php
namespace App\Services\Notifications;

use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class NotificationAccess
{
    public function __construct(private readonly TenantAccess $access) {}
    public function tenantId(): int { return $this->access->id(); }
    public function canManage(): bool { return $this->access->canManage('communications.manage'); }
    public function view(): void { abort_unless($this->canManage() || $this->access->canManage('communications.view'), 403); }
    public function manage(): void { $this->access->manage('communications.manage'); }
    public function audit(string $event, string $table, int $id, array $before = [], array $after = []): void
    { $this->access->record($event, $table, $id, $before, $after); }
    public function assertTransactional(array $tables): void
    {
        if (!\App\Support\Database\MySqlFamily::is()) return;
        foreach (array_unique($tables) as $table) {
            $engine = DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', $table)->value('ENGINE');
            if (strtolower((string) $engine) !== 'innodb') throw new RuntimeException("Convert {$table} to InnoDB before managing communications.");
        }
    }
    public function user(int $id): void
    {
        $exists = DB::table('tenant_users')->where('tenant_id', $this->tenantId())->where('user_id', $id)->where('status', 'active')->exists();
        if (!$exists) throw ValidationException::withMessages(['user_id' => 'Select an active institution user.']);
    }
    public static function id($raw): int
    {
        abort_unless((is_string($raw) || is_int($raw)) && ctype_digit((string)$raw) && (int)$raw > 0, 404);
        return (int)$raw;
    }
}
