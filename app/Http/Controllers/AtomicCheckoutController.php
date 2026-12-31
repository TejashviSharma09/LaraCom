<?php

namespace App\Http\Controllers;

use App\Actions\Checkout\CreateAtomicCheckout;
use App\DTOs\AtomicCheckoutData;
use App\Http\Requests\AtomicCheckoutRequest;
use App\Http\Resources\OrderResource;
use Illuminate\Http\JsonResponse;

class AtomicCheckoutController extends Controller
{
    public function store(AtomicCheckoutRequest $request, CreateAtomicCheckout $create): JsonResponse
    {
        $order = $create($request->user(), AtomicCheckoutData::fromArray($request->validated()));
        $attempt = $order->paymentAttempt;

        return response()->json(['data' => [
            'order' => (new OrderResource($order))->resolve($request),
            'expires_at' => $order->checkout_expires_at->toIso8601String(),
            'payment_attempt' => [
                'reference' => $attempt->reference,
                'gateway' => $attempt->gateway->value,
                'status' => $attempt->status->value,
                'environment' => $attempt->environment,
                'amount_minor' => $attempt->amount_minor,
                'currency' => $attempt->currency,
            ],
            'pricing' => $attempt->pricing_snapshot,
            'payable' => false,
        ]], $order->wasRecentlyCreated ? 201 : 200);
    }
}
