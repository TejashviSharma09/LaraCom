<?php

namespace App\Payments\Gateways;

use App\Contracts\PaymentGatewayClient;
use App\Models\PaymentAttempt;
use App\Payments\GatewayException;
use App\Payments\GatewaySession;
use App\Services\MinorMoney;
use Illuminate\Http\Client\PendingRequest;

final class PaypalGateway extends HttpGateway implements PaymentGatewayClient
{
    private const BASE = 'https://api-m.sandbox.paypal.com';
    protected function name(): string { return 'paypal'; }

    private function client(): PendingRequest
    {
        $data=$this->json($this->http()->baseUrl(self::BASE)->withBasicAuth($this->setting('client_id'),$this->setting('secret'))
            ->asForm()->post('v1/oauth2/token',['grant_type'=>'client_credentials']));
        if (!is_string($data['access_token']??null)) { throw new GatewayException; }
        return $this->http()->baseUrl(self::BASE)->withToken($data['access_token']);
    }

    public function initialize(PaymentAttempt $attempt): GatewaySession
    {
        $data=$this->json($this->client()->withHeaders(['PayPal-Request-Id'=>$attempt->reference])
            ->post('v2/checkout/orders',['intent'=>'CAPTURE','purchase_units'=>[[
                'reference_id'=>$attempt->reference, 'custom_id'=>$attempt->reference,
                'amount'=>['currency_code'=>$attempt->currency,'value'=>MinorMoney::toDecimal($attempt->amount_minor)],
            ]]]));
        $id=$this->id($data['id']??null);
        if (($data['status']??null)!=='CREATED') { throw new GatewayException; }
        // Client uses PayPal JS SDK with this server-created order ID; no provider-supplied redirect.
        return new GatewaySession($id,['order_id'=>$id]);
    }

    public function capture(PaymentAttempt $attempt): void
    {
        $this->json($this->client()->withHeaders(['PayPal-Request-Id'=>substr(hash('sha256','capture:'.$attempt->reference),0,32)])
            ->withBody('{}','application/json')->post('v2/checkout/orders/'.$this->id($attempt->provider_order_id).'/capture'));
    }

    public function inspect(PaymentAttempt $attempt): \App\Payments\PaymentObservation
    {
        $id=$this->id($attempt->provider_order_id);
        $data=$this->json($this->client()->get('v2/checkout/orders/'.$id));
        $units=$data['purchase_units']??[];
        if (($data['id']??null)!==$id || count($units)!==1 || ($units[0]['reference_id']??null)!==$attempt->reference
            || ($units[0]['amount']['currency_code']??null)!==$attempt->currency
            || $this->minor($units[0]['amount']['value']??null)!==$attempt->amount_minor) { throw new GatewayException; }
        if (($data['status']??null)==='COMPLETED') {
            $captures=$units[0]['payments']['captures']??[];
            if (count($captures)!==1 || ($captures[0]['status']??null)!=='COMPLETED'
                || ($captures[0]['amount']['currency_code']??null)!==$attempt->currency
                || $this->minor($captures[0]['amount']['value']??null)!==$attempt->amount_minor) { throw new GatewayException; }
            return new \App\Payments\PaymentObservation('captured',$this->id($captures[0]['id']??null));
        }
        return new \App\Payments\PaymentObservation(($data['status']??null)==='VOIDED'?'cancelled':'pending');
    }

    public function verifyWebhook(\Illuminate\Http\Request $request): ?\App\Payments\WebhookNotice
    {
        $event=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($event)) { throw new GatewayException; }
        $fields=['auth_algo'=>'PAYPAL-AUTH-ALGO','cert_url'=>'PAYPAL-CERT-URL','transmission_id'=>'PAYPAL-TRANSMISSION-ID',
            'transmission_sig'=>'PAYPAL-TRANSMISSION-SIG','transmission_time'=>'PAYPAL-TRANSMISSION-TIME'];
        $payload=['webhook_id'=>$this->setting('webhook_id'),'webhook_event'=>$event];
        foreach ($fields as $key=>$header) {
            $value=$request->header($header);
            if (!is_string($value) || $value==='' || strlen($value)>4096) { throw new GatewayException; }
            $payload[$key]=$value;
        }
        // PayPal verifies its own certificate URL; this server never fetches request-supplied URLs.
        $verified=$this->json($this->client()->post('v1/notifications/verify-webhook-signature',$payload));
        if (($verified['verification_status']??null)!=='SUCCESS') { throw new GatewayException; }
        $type=$event['event_type']??null;
        if (!in_array($type,['PAYMENT.CAPTURE.COMPLETED','PAYMENT.CAPTURE.DENIED','CHECKOUT.ORDER.APPROVED'],true)) { return null; }
        $remote=$type==='CHECKOUT.ORDER.APPROVED'?($event['resource']['id']??null):($event['resource']['supplementary_data']['related_ids']['order_id']??null);
        return new \App\Payments\WebhookNotice($this->id($event['id']??null),$type,$this->id($remote));
    }

    public function refund(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund): \App\Payments\RefundObservation
    {
        return $this->refundResult($attempt,$refund,$this->json($this->client()->withHeaders(['PayPal-Request-Id'=>$refund->reference])
            ->post('v2/payments/captures/'.$this->id($attempt->provider_payment_id).'/refund',[
                'amount'=>['value'=>MinorMoney::toDecimal($refund->amount_minor),'currency_code'=>$refund->currency],
                'invoice_id'=>$refund->reference,
            ])));
    }

    public function inspectRefund(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund): \App\Payments\RefundObservation
    {
        return $this->refundResult($attempt,$refund,$this->json($this->client()->get('v2/payments/refunds/'.$this->id($refund->provider_refund_id))));
    }

    private function refundResult(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund,array $data): \App\Payments\RefundObservation
    {
        $capturePath='/v2/payments/captures/'.$this->id($attempt->provider_payment_id);
        $links=collect($data['links']??[]);
        if (!$links->contains(fn($l)=>($l['rel']??null)==='up' && parse_url((string)($l['href']??''),PHP_URL_PATH)===$capturePath)
            || ($data['amount']['currency_code']??null)!==$refund->currency
            || $this->minor($data['amount']['value']??null)!==$refund->amount_minor) { throw new GatewayException; }
        return new \App\Payments\RefundObservation($this->id($data['id']??null),match($data['status']??null) {
            'COMPLETED'=>'succeeded','CANCELLED','FAILED'=>'failed',default=>'pending'
        });
    }
}
