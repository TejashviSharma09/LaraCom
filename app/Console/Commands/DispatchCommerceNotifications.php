<?php
namespace App\Console\Commands;
use App\Contracts\StoreSettings;
use App\Jobs\DeliverDomainEffect;
use App\Models\DomainEffect;
use App\Payments\SandboxGuard;
use App\Services\Notifications\DeliveryGuard;
use Illuminate\Console\Command;
final class DispatchCommerceNotifications extends Command {
    protected $signature='laracom:dispatch-notifications';
    protected $description='Queue bounded opt-in sandbox notification deliveries';
    public function handle(StoreSettings $settings): int {
        if (!DeliveryGuard::enabled()) {return self::SUCCESS;}
        foreach(['email','whatsapp'] as $transport) {
            if (!$settings->get('notifications.'.$transport.'_enabled')) { continue; }
            $channels=$transport==='email'?['stock_alert']:[];
            if (SandboxGuard::enabled()) { $channels=array_merge($channels,['receipt','shipment_notice']); }
            DomainEffect::query()->whereIn('channel',$channels)->whereIn('status',['ready_for_delivery','pending_delivery'])
                ->where(fn($q)=>$q->where('channel','!=','receipt')->orWhere('status','ready_for_delivery'))
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('domain_deliveries')->whereColumn('domain_deliveries.effect_id','domain_effects.id')->where('transport',$transport))
                ->orderBy('id')->limit(100)->pluck('id')->each(fn($id)=>DeliverDomainEffect::dispatch($id,$transport));
        }
        return self::SUCCESS;
    }
}
