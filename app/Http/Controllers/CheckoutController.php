<?php

namespace App\Http\Controllers;

use App\Contracts\CartPricing;
use App\DTOs\CartItem;
use App\Http\Requests\CheckoutQuoteRequest;
use Illuminate\Http\JsonResponse;

class CheckoutController extends Controller
{
    public function quote(CheckoutQuoteRequest $request, CartPricing $pricing): JsonResponse
    {
        return response()->json(['data' => $pricing->quote(array_map(CartItem::fromArray(...), $request->validated('items')))->toArray()]);
    }
}
