<?php
namespace Tests\Feature;
use App\Contracts\{PhoneTransport,StoreSettings};
use App\Jobs\DeliverDomainEffect;
use App\Models\{DomainDelivery,DomainEffect,DomainOutbox,PhoneChallenge,Role,User,VerifiedPhone};
use App\Mail\CommerceNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
class Phase4NotificationTest extends TestCase {
    use RefreshDatabase;
    public function test_otp_single_use_wrong_code_and_consent(): void {
        config(['commerce_notifications.enabled'=>true,'commerce_notifications.otp_key'=>str_repeat('x',64),'commerce_notifications.test_phones'=>['+15555550100']]);
        $transport=new class implements PhoneTransport {
            public string $code='';
            public function otp(string $recipient,string $code): string {$this->code=$code;return 'fixture';}
            public function whatsapp(string $recipient,string $template,array $variables): string {return 'fixture';}
        };
        $this->app->instance(PhoneTransport::class,$transport);
        $user=User::factory()->create();$user->markEmailAsVerified();$this->actingAs($user,'web');
        $id=$this->postJson('/api/v1/user/phone/challenge',['phone'=>'+15555550100','consent'=>true])->assertAccepted()->json('data.challenge_id');
        $this->assertNotEmpty($transport->code);$wrong=$transport->code==='111111'?'222222':'111111';
        $this->postJson('/api/v1/user/phone/verify',['challenge_id'=>$id,'code'=>$wrong])->assertUnprocessable();
        $this->assertSame(1,PhoneChallenge::findOrFail($id)->attempts);
        $this->postJson('/api/v1/user/phone/verify',['challenge_id'=>$id,'code'=>$transport->code])->assertOk();
        $this->postJson('/api/v1/user/phone/verify',['challenge_id'=>$id,'code'=>$transport->code])->assertUnprocessable();
        $this->assertNull(VerifiedPhone::firstOrFail()->whatsapp_opted_in_at);
        $this->putJson('/api/v1/user/phone/whatsapp-preference',['opt_in'=>true])->assertOk();
        $this->assertNotNull(VerifiedPhone::firstOrFail()->whatsapp_opted_in_at);
        $this->putJson('/api/v1/user/phone/whatsapp-preference',['opt_in'=>false])->assertOk();
        $this->assertNull(VerifiedPhone::firstOrFail()->whatsapp_opted_in_at);
    }
    public function test_stock_notification_mail_sandbox_and_duplicate_safe(): void {
        config(['commerce_notifications.enabled'=>true,'commerce_notifications.ops_email'=>'ops@example.test','commerce_notifications.test_emails'=>['ops@example.test']]);
        $admin=User::factory()->create(['role_id'=>Role::where('system_key','admin')->firstOrFail()->id]);$admin->markEmailAsVerified();
        app(StoreSettings::class)->set('notifications.email_enabled',true,0,$admin->id);
        Mail::fake();$event=DomainOutbox::create(['event_key'=>'fixture:stock','event_type'=>'inventory_low','subject_id'=>1,'payload'=>[],'available_at'=>now()]);
        $effect=DomainEffect::create(['outbox_id'=>$event->id,'channel'=>'stock_alert','recipient_key'=>'inventory-team','status'=>'pending_delivery','payload'=>['variant_id'=>1]]);
        $job=new DeliverDomainEffect($effect->id,'email');app()->call([$job,'handle']);app()->call([$job,'handle']);
        Mail::assertSent(CommerceNotice::class,1);$this->assertSame('submitted',DomainDelivery::firstOrFail()->status);
        $this->assertDatabaseCount('domain_deliveries',1);
    }
    public function test_callback_rejects_invalid_signature(): void {
        config(['commerce_notifications.enabled'=>true,'commerce_notifications.twilio.token'=>'fixture','commerce_notifications.twilio.callback'=>'https://example.test/api/v1/webhooks/twilio/status']);
        $this->post('/api/v1/webhooks/twilio/status',['MessageStatus'=>'delivered'],['X-Twilio-Signature'=>'wrong'])->assertForbidden();
    }
    public function test_signed_callback_is_monotonic_and_account_bound(): void {
        $url='https://example.test/api/v1/webhooks/twilio/status';
        $account='AC'.str_repeat('a',32);$sid='SM'.str_repeat('b',32);
        config(['commerce_notifications.enabled'=>true,'commerce_notifications.twilio.token'=>'fixture',
            'commerce_notifications.twilio.sid'=>$account,'commerce_notifications.twilio.callback'=>$url]);
        $event=DomainOutbox::create(['event_key'=>'fixture:callback','event_type'=>'order_paid','subject_id'=>1,'payload'=>[],'available_at'=>now()]);
        $effect=DomainEffect::create(['outbox_id'=>$event->id,'channel'=>'receipt','recipient_key'=>'order:1','status'=>'ready_for_delivery','payload'=>[]]);
        $delivery=DomainDelivery::create(['effect_id'=>$effect->id,'transport'=>'whatsapp','status'=>'submitted','provider_sid'=>$sid]);
        $send=function(string $status,string $accountSid) use($url,$sid) {
            $params=['AccountSid'=>$accountSid,'MessageSid'=>$sid,'MessageStatus'=>$status];
            $signature=(new \Twilio\Security\RequestValidator('fixture'))->computeSignature($url,$params);
            return $this->call('POST','/api/v1/webhooks/twilio/status',[],[],[],[
                'CONTENT_TYPE'=>'application/x-www-form-urlencoded','HTTP_X_TWILIO_SIGNATURE'=>$signature,
            ],http_build_query($params));
        };
        $send('delivered','AC'.str_repeat('c',32))->assertForbidden();
        $send('delivered',$account)->assertNoContent();
        $send('sent',$account)->assertNoContent();
        $this->assertSame('delivered',$delivery->fresh()->status);
    }
}
