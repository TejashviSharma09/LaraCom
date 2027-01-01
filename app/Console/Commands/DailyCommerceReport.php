<?php
namespace App\Console\Commands;
use App\Models\Order;
use Illuminate\Console\Command;
use Carbon\CarbonImmutable;
final class DailyCommerceReport extends Command {
    protected $signature='laracom:daily-report {--date= : UTC YYYY-MM-DD}';
    protected $description='Read-only UTC order creation counts by current status; not revenue';
    public function handle(): int {
        $date=$this->option('date')??now('UTC')->subDay()->toDateString();
        try { $start=CarbonImmutable::createFromFormat('!Y-m-d',$date,'UTC'); } catch(\Throwable) { return self::FAILURE; }
        if (!$start || $start->format('Y-m-d')!==$date) { return self::FAILURE; }
        $this->line(json_encode(['date'=>$date,'orders'=>Order::where('created_at','>=',$start)->where('created_at','<',$start->addDay())->selectRaw('status,currency,count(*) as total')->groupBy('status','currency')->get()],JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
