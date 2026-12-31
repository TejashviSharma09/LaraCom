<?php

namespace App\Payments\Gateways;

use App\Contracts\PaymentGatewayClient;
use App\Models\PaymentAttempt;
use App\Payments\GatewayException;
use App\Payments\GatewaySession;
use Illuminate\Http\Client\PendingRequest;

final class RazorpayGateway extends HttpGateway implements PaymentGatewayClient
{
    protected function name(): string { return 'razorpay'; }

    private function client(): PendingRequest
    {
        $key=$this->setting('key');
        if (!str_starts_with($key,'rzp_test_')) { throw new GatewayException; }
        return $this->http()->baseUrl('https://api.razorpay.com/v1')->withBasicAuth($key,$this->setting('secret'));
    }

    public function initialize(PaymentAttempt $attempt): GatewaySession
    {
        $data=$this->json($this->client()->post('orders',['amount'=>$attempt->amount_minor,
            'currency'=>$attempt->currency,'receipt'=>$attempt->reference,'partial_payment'=>false,
            'notes'=>['laracom_reference'=>$attempt->reference]]));
        if (($data['amount']??null)!==$attempt->amount_minor || ($data['currency']??null)!==$attempt->currency
            || ($data['receipt']??null)!==$attempt->reference || ($data['status']??null)!=='created') { throw new GatewayException; }
        $id=$this->id($data['id']??null);
        return new GatewaySession($id,['order_id'=>$id,'key'=>$this->setting('key')]);
    }

    public function inspect(PaymentAttempt $attempt): \App\Payments\PaymentObservation
    {
        $id=$this->id($attempt->provider_order_id);
        $order=$this->json($this->client()->get('orders/'.$id));
        if (($order['id']??null)!==$id || ($order['receipt']??null)!==$attempt->reference
            || ($order['amount']??null)!==$attempt->amount_minor || ($order['currency']??null)!==$attempt->currency) { throw new GatewayException; }
        if (($order['status']??null)!=='paid') { return new \App\Payments\PaymentObservation('pending'); }
        $data=$this->json($this->client()->get('orders/'.$id.'/payments'));
        $captured=array_values(array_filter($data['items']??[],fn($p)=>($p['status']??null)==='captured'));
        if (($order['amount_paid']??null)!==$attempt->amount_minor || count($captured)!==1
            || ($captured[0]['order_id']??null)!==$id || ($captured[0]['amount']??null)!==$attempt->amount_minor
            || ($captured[0]['currency']??null)!==$attempt->currency || ($captured[0]['amount_refunded']??null)!==0) { throw new GatewayException; }
        return new \App\Payments\PaymentObservation('captured',$this->id($captured[0]['id']??null));
    }

    public function verifyWebhook(\Illuminate\Http\Request $request): ?\App\Payments\WebhookNotice
    {
        $expected=hash_hmac('sha256',$request->getContent(),$this->setting('webhook_secret'));
        if (!hash_equals($expected,(string)$request->header('X-Razorpay-Signature'))) { throw new GatewayException; }
        $event=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);
        $type=$event['event']??null;
        if (!in_array($type,['payment.captured','payment.failed','order.paid'],true)) { return null; }
        $id=$event['payload']['order']['entity']['id']??$event['payload']['payment']['entity']['order_id']??null;
        return new \App\Payments\WebhookNotice($this->id($request->header('X-Razorpay-Event-Id')),$type,$this->id($id));
    }

    public function refund(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund): \App\Payments\RefundObservation
    {
        return $this->refundResult($attempt,$refund,$this->json($this->client()->post('payments/'.$this->id($attempt->provider_payment_id).'/refund',
            ['amount'=>$refund->amount_minor,'receipt'=>$refund->reference,'notes'=>['laracom_refund'=>$refund->reference]])));
    }

    public function inspectRefund(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund): \App\Payments\RefundObservation
    {
        return $this->refundResult($attempt,$refund,$this->json($this->client()->get('payments/'.$this->id($attempt->provider_payment_id).'/refunds/'.$this->id($refund->provider_refund_id))));
    }

    private function refundResult(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund,array $data): \App\Payments\RefundObservation
    {
        if (($data['payment_id']??null)!==$attempt->provider_payment_id || ($data['amount']??null)!==$refund->amount_minor
            || ($data['currency']??null)!==$refund->currency || ($data['receipt']??null)!==$refund->reference) { throw new GatewayException; }
        return new \App\Payments\RefundObservation($this->id($data['id']??null),match($data['status']??null) {
            'processed'=>'succeeded','failed'=>'failed',default=>'pending'
        });
    }
}
