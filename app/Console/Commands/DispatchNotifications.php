<?php
namespace App\Console\Commands;

use App\Services\Notifications\NotificationMessageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DispatchNotifications extends Command
{
    protected $signature = 'communications:dispatch {--limit=50 : Maximum messages per run}';
    protected $description = 'Submit due queued notifications to configured email and SMS transports';
    public function handle(NotificationMessageService $service): int
    {
        $limit=max(1,min(500,(int)$this->option('limit')));
        $rows=DB::table('notif_messages')->whereIn('status',['queued','scheduled'])
            ->where(fn($q)=>$q->whereNull('scheduled_at')->orWhere('scheduled_at','<=',now()))
            ->orderBy('id')->limit($limit)->get(['id','tenant_id']);
        $sent=0;
        foreach ($rows as $row) {
            try { if ($service->dispatch((int)$row->tenant_id,(int)$row->id)) $sent++; }
            catch(Throwable $e) { $this->error('Message '.$row->id.': '.$e->getMessage()); }
        }
        $this->info("Processed {$sent} message(s).");
        return self::SUCCESS;
    }
}
