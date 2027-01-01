<?php
namespace App\Jobs;
use App\Contracts\{PhoneTransport,StoreSettings};
use App\Mail\CommerceNotice;
use App\Models\{DomainDelivery,DomainEffect,Order,User,VerifiedPhone};
use App\Payments\SandboxGuard;
use App\Services\Notifications\DeliveryGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\{DB,Mail};
final class DeliverDomainEffect implements ShouldQueue {
    use Queueable;
    public int $tries=1;public int $timeout=30;
    public function __construct(public int $effectId,public string $transport) { $this->onQueue('notifications'); }
    public function handle(StoreSettings $settings,PhoneTransport $phone): void {
        if (!DeliveryGuard::enabled()||!in_array($this->transport,['email','whatsapp'],true)||!$settings->get('notifications.'.$this->transport.'_enabled')) { return; }
        $effect=DomainEffect::find($this->effectId);
        if (!$effect || !in_array($effect->channel,['receipt','shipment_notice','stock_alert'],true)) { return; }
        if ($effect->channel==='receipt' && $effect->status!=='ready_for_delivery') { return; }
        if ($effect->channel!=='receipt' && $effect->status!=='pending_delivery') { return; }
        if ($effect->channel!=='stock_alert' && !SandboxGuard::enabled()) { return; }
        $order=$effect->channel==='stock_alert'?null:Order::find($effect->payload['order_id']??null);
        $user=$order?User::find($order->user_id):null;
        $locale=in_array($user?->locale,['en','hi','fr'],true)?$user->locale:'en';
        $target=null;
        if ($this->transport==='email') {
            $target=$effect->channel==='stock_alert'?config('commerce_notifications.ops_email'):($user?->hasVerifiedEmail()?$user->email:null);
            if (!is_string($target)||!DeliveryGuard::email($target)) { $target=null; }
        } elseif ($user?->hasVerifiedEmail()) {
            $verified=VerifiedPhone::where('user_id',$user->id)->first();
            if ($verified?->whatsapp_opted_in_at && DeliveryGuard::phone($verified->recipient)) { $target=$verified->recipient; }
        }
        $template=config('commerce_notifications.twilio.templates.'.$effect->channel.'.'.$locale);
        if ($this->transport==='whatsapp' && !$template) { $target=null; }
        $claim=DB::transaction(function() use($target){
            DomainEffect::query()->lockForUpdate()->findOrFail($this->effectId);
            if (DomainDelivery::where(['effect_id'=>$this->effectId,'transport'=>$this->transport])->exists()) { return null; }
            return DomainDelivery::create(['effect_id'=>$this->effectId,'transport'=>$this->transport,'status'=>$target?'sending':'suppressed']);
        },3);
        if (!$claim || !$target) { return; }
        // Sending happens outside DB locks. Recheck consent immediately before the provider call.
        if ($this->transport==='whatsapp') {
            $current=VerifiedPhone::where('user_id',$user->id)->first();
            if (!$current?->whatsapp_opted_in_at || $current->recipient!==$target) {
                $claim->update(['status'=>'suppressed']);return;
            }
        }
        $subjectId=(int)($order?->id??$effect->payload['variant_id']??0);
        $translation=match($effect->channel){'receipt'=>'receipt','shipment_notice'=>'shipment',default=>'stock'};
        try {
            if ($this->transport==='email') {
                Mail::to($target)->send((new CommerceNotice(trans('commerce.'.$translation,[],$locale),$subjectId))->locale($locale));
                $claim->update(['status'=>'submitted']);
            } else {
                $sid=$phone->whatsapp($target,$template,['1'=>(string)$subjectId]);
                $claim->update(['status'=>'submitted','provider_sid'=>$sid]);
            }
        } catch(\Throwable $e) {
            $claim->update(['status'=>'uncertain']);
            logger()->warning('Commerce delivery uncertain',['delivery_id'=>$claim->id,'type'=>$e::class]);
        }
    }
}
