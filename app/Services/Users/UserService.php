<?php
namespace App\Services\Users;
use App\Models\System\SysUser;
use App\Services\Support\BaseService;
use App\Services\Audit\AuditService;
class UserService extends BaseService {
    public function __construct(\App\Support\Tenancy\TenantContext $tenantContext, private readonly AuditService $audit) { parent::__construct($tenantContext); }
    public function create(array $data): SysUser {
        return $this->transaction(function () use ($data) {
            $record=SysUser::query()->create(array_merge([], $data));
            $this->audit->record('sysuser.created',$record,[], $record->getAttributes());
            return $record->fresh();
        });
    }
    public function update(SysUser $record,array $data): SysUser {
        return $this->transaction(function () use ($record,$data) {
            $before=$record->getOriginal(); $record->fill($data)->save();
            $this->audit->record('sysuser.updated',$record,$before,$record->getAttributes());
            return $record->fresh();
        });
    }
    public function delete(SysUser $record): void {
        $this->transaction(function () use ($record) { $this->audit->record('sysuser.deleted',$record,$record->getAttributes(),[]); $record->delete(); });
    }
}
