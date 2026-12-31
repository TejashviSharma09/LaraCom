<?php
namespace App\Console\Commands;

use App\Jobs\ProcessPaymentEvent;
use App\Models\PaymentEvent;
use App\Payments\SandboxGuard;
use Illuminate\Console\Command;

class ProcessPaymentEvents extends Command
{
    protected $signature='laracom:process-payment-events';
    protected $description='Dispatch due verified sandbox webhook inbox records';
    public function handle(): int
    {
        if (!SandboxGuard::enabled()) { return self::SUCCESS; }
        PaymentEvent::query()->where('status','pending')->where(fn($q)=>$q->whereNull('next_attempt_at')->orWhere('next_attempt_at','<=',now()))
            ->orderBy('id')->limit(100)->pluck('id')->each(fn($id)=>ProcessPaymentEvent::dispatch($id));
        return self::SUCCESS;
    }
}
