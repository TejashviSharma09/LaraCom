<?php

namespace App\Payments\Gateways;

use App\Contracts\PaymentGatewayClient;
use App\Models\PaymentAttempt;
use App\Payments\GatewayException;
use App\Payments\GatewaySession;
use Illuminate\Http\Client\PendingRequest;

final class StripeGateway extends HttpGateway implements PaymentGatewayClient
{
    protected function name(): string { return 'stripe'; }

    private function client(): PendingRequest
    {
        $secret=$this->setting('secret');
        if (!str_starts_with($secret,'sk_test_') && !str_starts_with($secret,'rk_test_')) { throw new GatewayException; }
        return $this->http()->baseUrl('https://api.stripe.com/v1')->withToken($secret)->asForm();
    }

    public function initialize(PaymentAttempt $attempt): GatewaySession
    {
        $data=$this->json($this->client()->withHeaders(['Idempotency-Key'=>$attempt->reference])
            ->post('payment_intents', ['amount'=>$attempt->amount_minor,'currency'=>strtolower($attempt->currency),
                'automatic_payment_methods'=>['enabled'=>'true'], 'metadata'=>['laracom_reference'=>$attempt->reference]]));
        if (($data['livemode']??null)!==false || ($data['amount']??null)!==$attempt->amount_minor
            || strtoupper((string)($data['currency']??''))!==$attempt->currency
            || ($data['metadata']['laracom_reference']??null)!==$attempt->reference
            || !is_string($data['client_secret']??null)) { throw new GatewayException; }
        return new GatewaySession($this->id($data['id']??null), ['client_secret'=>$data['client_secret']]);
    }

    public function inspect(PaymentAttempt $attempt): \App\Payments\PaymentObservation
    {
        $id=$this->id($attempt->provider_order_id);
        $data=$this->json($this->client()->get('payment_intents/'.$id));
        if (($data['id']??null)!==$id || ($data['livemode']??null)!==false
            || ($data['amount']??null)!==$attempt->amount_minor || strtoupper((string)($data['currency']??''))!==$attempt->currency
            || ($data['metadata']['laracom_reference']??null)!==$attempt->reference) { throw new GatewayException; }
        if (($data['status']??null)==='succeeded') {
            if (($data['amount_received']??null)!==$attempt->amount_minor) { throw new GatewayException; }
            return new \App\Payments\PaymentObservation('captured',$id);
        }
        return new \App\Payments\PaymentObservation(($data['status']??null)==='canceled'?'cancelled':'pending');
    }

    public function verifyWebhook(\Illuminate\Http\Request $request): ?\App\Payments\WebhookNotice
    {
        try {
            $event=\Stripe\Webhook::constructEvent($request->getContent(),(string)$request->header('Stripe-Signature'),$this->setting('webhook_secret'));
        } catch (\Throwable) { throw new GatewayException; }
        if ($event->livemode!==false) { throw new GatewayException; }
        if (!in_array($event->type,['payment_intent.succeeded','payment_intent.canceled','payment_intent.payment_failed'],true)) { return null; }
        return new \App\Payments\WebhookNotice($this->id($event->id),$event->type,$this->id($event->data->object->id));
    }

    public function refund(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund): \App\Payments\RefundObservation
    {
        return $this->refundResult($attempt,$refund,$this->json($this->client()->withHeaders(['Idempotency-Key'=>$refund->reference])
            ->post('refunds',['payment_intent'=>$this->id($attempt->provider_payment_id),'amount'=>$refund->amount_minor,
                'metadata'=>['laracom_refund'=>$refund->reference]])));
    }

    public function inspectRefund(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund): \App\Payments\RefundObservation
    {
        return $this->refundResult($attempt,$refund,$this->json($this->client()->get('refunds/'.$this->id($refund->provider_refund_id))));
    }

    private function refundResult(PaymentAttempt $attempt, \App\Models\PaymentRefund $refund,array $data): \App\Payments\RefundObservation
    {
        if (($data['payment_intent']??null)!==$attempt->provider_payment_id || ($data['amount']??null)!==$refund->amount_minor
            || strtoupper((string)($data['currency']??''))!==$refund->currency
            || ($data['metadata']['laracom_refund']??null)!==$refund->reference) { throw new GatewayException; }
        return new \App\Payments\RefundObservation($this->id($data['id']??null),match($data['status']??null) {
            'succeeded'=>'succeeded','failed','canceled'=>'failed',default=>'pending'
        });
    }
}
