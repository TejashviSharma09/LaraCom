<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\{CommerceTransfer,DomainOutbox,PaymentEvent};
final class CommerceOpsStatus extends Command {
    protected $signature='laracom:ops-status {--fail-on-backlog}';
    protected $description='Read-only operational queue/outbox/heartbeat counts without personal data';
    public function handle(): int {
        $pending=DomainOutbox::whereNull('processed_at')->whereNull('failed_at')->count();
        $failed=DomainOutbox::whereNotNull('failed_at')->count();
        $old=DomainOutbox::whereNull('processed_at')->whereNull('failed_at')->where('created_at','<',now()->subMinutes(30))->count();
        $review=PaymentEvent::where('status','review')->count();
        $this->line(json_encode(['domain_pending'=>$pending,'domain_failed'=>$failed,'domain_old'=>$old,
            'payment_review'=>$review,'transfers_queued'=>CommerceTransfer::where('status','queued')->count(),
            'transfers_failed'=>CommerceTransfer::where('status','failed')->count(),
            'heartbeats'=>DB::table('operation_heartbeats')->get()],JSON_THROW_ON_ERROR));
        return $this->option('fail-on-backlog') && ($failed||$old||$review)?self::FAILURE:self::SUCCESS;
    }
}
