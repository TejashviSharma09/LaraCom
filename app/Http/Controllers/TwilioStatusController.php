<?php
namespace App\Http\Controllers;
use App\Models\DomainDelivery;
use App\Services\Notifications\DeliveryGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Twilio\Security\RequestValidator;
final class TwilioStatusController extends Controller {
    public function receive(Request $request) {
        abort_unless(DeliveryGuard::enabled(),503);
        $token=config('commerce_notifications.twilio.token');$url=config('commerce_notifications.twilio.callback');
        abort_unless(is_string($token)&&$token!==''&&is_string($url)&&str_starts_with($url,'https://')&&$request->getQueryString()===null,400);
        abort_if(strlen($request->getContent())>65536,413);
        // Use raw form values rather than Laravel's trimmed/null-converted input.
        parse_str($request->getContent(),$params);
        if (!$params) { $params=$request->request->all(); }
        foreach($params as $value) { abort_unless(is_string($value),400); }
        abort_unless((new RequestValidator($token))->validate((string)$request->header('X-Twilio-Signature'),$url,$params),403);
        abort_unless(($params['AccountSid']??null)===config('commerce_notifications.twilio.sid'),403);
        $sid=$params['MessageSid']??null;$status=$params['MessageStatus']??null;
        abort_unless(is_string($sid)&&preg_match('/^(SM|MM)[a-fA-F0-9]{32}$/D',$sid)&&is_string($status),400);
        $next=match($status){'delivered','read'=>'delivered','failed','undelivered'=>'failed','sent'=>'sent',default=>null};
        if (!$next) { return response()->noContent(); }
        DB::transaction(function() use($sid,$next) {
            $row=DomainDelivery::where('provider_sid',$sid)->where('transport','whatsapp')->lockForUpdate()->first();
            abort_unless($row,503); // may race the provider response; do not silently lose it
            if (in_array($row->status,['submitted','sent'],true)) { $row->update(['status'=>$next]); }
        },3);
        return response()->noContent();
    }
}
