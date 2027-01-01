<?php
namespace App\Services\Notifications;
use App\Contracts\PhoneTransport;
use Illuminate\Support\Facades\Http;
final class TwilioTransport implements PhoneTransport {
    public function otp(string $recipient,string $code): string {
        return $this->send($recipient,['To'=>$recipient,'From'=>config('commerce_notifications.twilio.sms_from'),'Body'=>'LaraCom verification code: '.$code.' (expires in 5 minutes).']);
    }
    public function whatsapp(string $recipient,string $template,array $variables): string {
        $callback=config('commerce_notifications.twilio.callback');
        if (!is_string($callback)||!str_starts_with($callback,'https://')||!preg_match('/^HX[a-fA-F0-9]{32}$/D',$template)) {throw new \RuntimeException('Template or callback not configured');}
        return $this->send($recipient,['To'=>'whatsapp:'.$recipient,'From'=>config('commerce_notifications.twilio.whatsapp_from'),
            'ContentSid'=>$template,'ContentVariables'=>json_encode($variables,JSON_THROW_ON_ERROR),'StatusCallback'=>$callback]);
    }
    private function send(string $recipient,array $data): string {
        $sid=config('commerce_notifications.twilio.sid');$token=config('commerce_notifications.twilio.token');
        if (!DeliveryGuard::phone($recipient)||!is_string($sid)||!preg_match('/^AC[a-fA-F0-9]{32}$/D',$sid)||!is_string($token)||$token===''||empty($data['From'])) {
            throw new \RuntimeException('Phone delivery not configured');
        }
        // A timeout may mean provider accepted the message; no automatic write retries.
        $response=Http::asForm()->withBasicAuth($sid,$token)->connectTimeout(3)->timeout(10)->withoutRedirecting()
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json',$data);
        $message=$response->json('sid');
        if (!$response->successful()||!is_string($message)||!preg_match('/^(SM|MM)[a-fA-F0-9]{32}$/D',$message)) { throw new \RuntimeException('Phone delivery not confirmed'); }
        return $message;
    }
}
