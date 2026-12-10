<?php
namespace App\Models\Accounting;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class AccJournalSetting extends Model
{
    use BelongsToTenant;
    protected $table='acc_journal_settings';
    protected $primaryKey='tenant_id';
    public $incrementing=false;
    protected $keyType='int';
    protected $guarded=['*'];
    protected $casts=['separate_poster'=>'boolean'];
}
