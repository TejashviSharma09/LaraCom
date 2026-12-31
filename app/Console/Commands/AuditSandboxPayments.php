<?php
namespace App\Console\Commands;
use App\Models\{CommerceOutbox,PaymentAttempt,PaymentEvent,PaymentRefund};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditSandboxPayments extends Command
{
    protected $signature='laracom:payments-audit {--confirm-snapshot}';
    protected $description='Read-only local sandbox payment review and reconciliation report';
    public function handle(): int
    {
        if (!app()->environment(['local','testing']) || !$this->option('confirm-snapshot')) { return self::FAILURE; }
        $totals=DB::table('payment_refunds')->where('status','!=','failed')->select('payment_attempt_id')
            ->selectRaw('SUM(amount_minor) AS reserved_minor')->groupBy('payment_attempt_id');
        $over=DB::table('payment_attempts as p')->joinSub($totals,'r','r.payment_attempt_id','=','p.id')
            ->whereColumn('r.reserved_minor','>','p.amount_minor')->count();
        $report=[
            'attempt_states'=>PaymentAttempt::query()->where('environment','sandbox')->select('status')->selectRaw('COUNT(*) AS n')->groupBy('status')->pluck('n','status'),
            'refund_states'=>PaymentRefund::query()->select('status')->selectRaw('COUNT(*) AS n')->groupBy('status')->pluck('n','status'),
            'unknown_attempts'=>PaymentAttempt::query()->whereIn('status',['initializing','uncertain'])->whereNull('provider_order_id')->pluck('reference')->all(),
            'unknown_refunds'=>PaymentRefund::query()->whereIn('status',['submitting','uncertain'])->whereNull('provider_refund_id')->pluck('reference')->all(),
            'review_events'=>PaymentEvent::query()->where('status','review')->count(),
            'unpublished_outbox'=>CommerceOutbox::query()->whereNull('published_at')->count(),
            'refund_budget_mismatch'=>$over,
        ];
        $this->line(json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        return $over || $report['unknown_attempts'] || $report['unknown_refunds'] || $report['review_events'] ? self::FAILURE : self::SUCCESS;
    }
}
