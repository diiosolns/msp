<?php
namespace App\Services\Audit;

use App\Support\TenantAccess;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class AuditAccess
{
    public function __construct(private readonly TenantAccess $access) {}

    public function tenantId(): int
    {
        $id = $this->access->id();
        abort_unless(is_numeric($id) && (int) $id > 0, 403, 'Tenant context required.');
        return (int) $id;
    }

    public function viewAudit(): void
    {
        abort_unless($this->access->canManage('audit.view'), 403);
    }

    public function viewSecurity(): void
    {
        abort_unless($this->access->canManage('audit.security.view'), 403);
    }

    public function exportAudit(): void
    {
        abort_unless($this->access->canManage('audit.view') && $this->access->canManage('audit.export'), 403);
    }

    public function exportSecurity(): void
    {
        abort_unless($this->access->canManage('audit.security.view') && $this->access->canManage('audit.security.export'), 403);
    }

    public function viewCompliance(): void
    {
        abort_unless($this->access->canManage('compliance.view'), 403);
    }

    public static function id($raw): int
    {
        abort_unless((is_string($raw) || is_int($raw)) && ctype_digit((string) $raw) && (int) $raw > 0, 404);
        return (int) $raw;
    }

    public function assertInnoDB(string $table): void
    {
        if (!\App\Support\Database\MySqlFamily::is()) return;
        $engine = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)->value('ENGINE');
        if (strtolower((string) $engine) !== 'innodb') {
            throw new RuntimeException("Convert {$table} to InnoDB before writing audit records.");
        }
    }
}
