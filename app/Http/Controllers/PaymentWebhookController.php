<?php

namespace App\Http\Controllers;

use App\Enums\PaymentGateway;
use App\Models\PaymentEvent;
use App\Payments\{GatewayManager,SandboxGuard};
use Illuminate\Http\{JsonResponse,Request};

class PaymentWebhookController extends Controller
{
    public function receive(Request $request,string $gateway,GatewayManager $manager): JsonResponse
    {
        SandboxGuard::requireEnabled();
        $kind=PaymentGateway::tryFrom($gateway);
        abort_unless($kind!==null,404);
        abort_if(strlen($request->getContent())>262144,413);
        try {
            $driver=$manager->driver($kind);
            $account=$driver->account();
            $notice=$driver->verifyWebhook($request);
        } catch (\Throwable) { abort(400,'Webhook could not be verified.'); }
        if (!$notice) { return response()->json(['accepted'=>true,'ignored'=>true]); }
        $hash=hash('sha256',$request->getContent());
        $event=PaymentEvent::query()->firstOrCreate(['gateway'=>$gateway,'provider_account'=>$account,'event_id'=>$notice->eventId],
            ['event_type'=>$notice->type,'provider_order_id'=>$notice->orderId,'payload_hash'=>$hash,'status'=>'pending']);
        abort_unless(hash_equals($event->payload_hash,$hash),409,'Conflicting event identifier.');
        // Durable inbox committed before acknowledgement. Scheduler dispatches processing jobs.
        return response()->json(['accepted'=>true],202);
    }
}
