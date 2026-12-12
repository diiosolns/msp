<?php
namespace App\Console\Commands;

use App\Services\Notifications\NotificationMessageService;
use App\Support\TenantPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Submits due queued messages. Scheduled every minute with an overlap lock (routes/console.php); each message is
 * also claimed atomically, so two workers never send the same message. Phase 8:
 * - messages a dead worker left "processing" are failed with "delivery unknown" (never resent automatically);
 * - messages of an institution that is not active, or that switched notifications off, stay queued;
 * - transient provider refusals are retried with backoff by the service (config communications.retry).
 */
final class DispatchNotifications extends Command
{
    protected $signature = 'communications:dispatch {--limit=50 : Maximum messages per run}';
    protected $description = 'Submit due queued notifications to configured email and SMS transports';
    public function handle(NotificationMessageService $service): int
    {
        $limit=max(1,min(500,(int)$this->option('limit')));
        $recovered=$service->recoverStale((int)config('scheduler.stale_processing_minutes',15));
        if ($recovered) $this->warn("Marked {$recovered} interrupted message(s) as failed (delivery unknown).");

        $held=[];
        foreach (DB::table('tenant_institutions')->get(['id','status']) as $t) {
            if ($t->status!=='active' || !filter_var(TenantPolicy::get((int)$t->id,'notifications.enabled') ?? true, FILTER_VALIDATE_BOOLEAN)) $held[]=(int)$t->id;
        }
        $rows=DB::table('notif_messages')->whereIn('status',['queued','scheduled'])
            ->where(fn($q)=>$q->whereNull('scheduled_at')->orWhere('scheduled_at','<=',now()))
            ->when($held, fn($q)=>$q->whereNotIn('tenant_id',$held))
            ->orderBy('id')->limit($limit)->get(['id','tenant_id']);
        $sent=0; $failed=0;
        foreach ($rows as $row) {
            try { if ($service->dispatch((int)$row->tenant_id,(int)$row->id)) $sent++; }
            catch(Throwable $e) { $failed++; report($e); $this->error('Message '.$row->id.': '.$e->getMessage()); }
        }
        $this->info("Processed {$sent} message(s).".($held ? ' Held for '.count($held).' institution(s) that are inactive or have notifications switched off.' : ''));
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
