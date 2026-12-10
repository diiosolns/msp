<?php
namespace App\Models\Accounting;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AccJournalLine extends Model
{
    use BelongsToTenant;
    protected $table='acc_journal_lines';
    protected $guarded=['*'];
    protected $casts=['debit'=>'decimal:4','credit'=>'decimal:4','base_debit'=>'decimal:4','base_credit'=>'decimal:4'];
    public function journal(): BelongsTo { return $this->belongsTo(AccJournalEntry::class,'journal_entry_id'); }
}
