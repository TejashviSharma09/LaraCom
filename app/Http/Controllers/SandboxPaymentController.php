<?php

namespace App\Http\Controllers;

use App\Actions\Payments\{CapturePaypalPayment,InitializePayment};
use Illuminate\Http\{JsonResponse,Request};

class SandboxPaymentController extends Controller
{
    public function initialize(Request $request, int $order, InitializePayment $initialize): JsonResponse
    {
        $attempt=$initialize($request->user(),$order);
        $client = $attempt->client_session;
        if ($attempt->gateway === \App\Enums\PaymentGateway::PayPal) {
            $client['paypal_client_id'] = config('payments.paypal.client_id');
        }
        return response()->json(['data'=>['reference'=>$attempt->reference,'gateway'=>$attempt->gateway->value,
            'status'=>$attempt->status->value,'environment'=>'sandbox','amount_minor'=>$attempt->amount_minor,
            'currency'=>$attempt->currency,'client'=>$client,'payable'=>false]])->header('Cache-Control','no-store');
    }

    public function capture(Request $request,int $order,CapturePaypalPayment $capture): JsonResponse
    {
        $attempt=$capture($request->user(),$order);
        return response()->json(['data'=>['reference'=>$attempt->reference,'status'=>$attempt->status->value,'payable'=>false]],202);
    }
}
