<?php
namespace App\Models\Accounting;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Append-only workflow audit history. */
final class AccJournalEvent extends Model
{
    use BelongsToTenant;
    protected $table='acc_journal_events';
    public $timestamps=false;
    protected $guarded=['*'];
    protected $casts=['created_at'=>'datetime'];
}
