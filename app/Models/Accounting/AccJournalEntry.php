<?php
namespace App\Models\Accounting;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Read model. All workflow mutations must use JournalWorkflowService. */
final class AccJournalEntry extends Model
{
    use BelongsToTenant;
    protected $table='acc_journal_entries';
    protected $guarded=['*'];
    protected $casts=[
        'total_debit'=>'decimal:4','total_credit'=>'decimal:4','exchange_rate'=>'decimal:8',
        'requires_separate_poster'=>'boolean','submitted_at'=>'datetime','approved_at'=>'datetime',
        'posted_at'=>'datetime','rejected_at'=>'datetime',
    ];
    public function lines(): HasMany { return $this->hasMany(AccJournalLine::class,'journal_entry_id'); }
    public function events(): HasMany { return $this->hasMany(AccJournalEvent::class,'journal_entry_id'); }
}
