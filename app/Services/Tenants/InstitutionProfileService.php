<?php
namespace App\Services\Tenants;

use App\Models\Tenancy\TenantInstitution;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class InstitutionProfileService
{
    public function __construct(private readonly TenantManagementAccess $access) {}

    public function current(): TenantInstitution
    {
        return TenantInstitution::query()->whereKey($this->access->id())->firstOrFail();
    }

    public function update(array $data, ?UploadedFile $logo = null): TenantInstitution
    {
        $this->access->manage('profile');
        $this->access->transactional(['tenant_institutions']);
        // Phase 9D: private disk, served by MediaController (no storage link or APP_URL needed).
        $path = $logo?->store('tenant-logos/' . $this->access->id(), 'local');
        $previous = null;
        try {
            $institution = DB::transaction(function () use ($data, $path, &$previous) {
                $record = TenantInstitution::query()->whereKey($this->access->id())->lockForUpdate()->firstOrFail();
                $before = $record->only(array_keys($data));
                // Regulatory identity, tenant ID, billing currency and status are deliberately immutable here.
                $record->fill($data);
                if ($path) { $previous = $record->logo_path; $record->logo_path = $path; }
                $record->save();
                $this->access->audit('tenant.profile.updated', 'tenant_institutions', (int) $record->id,
                    $before, $record->only(array_keys($data)));
                return $record->fresh();
            });
            if ($previous && str_starts_with((string) $previous, 'tenant-logos/')) {
                Storage::disk('local')->delete($previous);
                Storage::disk('public')->delete($previous);
            }
            return $institution;
        } catch (\Throwable $e) {
            if ($path) Storage::disk('local')->delete($path);
            throw $e;
        }
    }
}
