<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class PaymentController extends Controller
{
    // Legacy endpoint names remain reachable only to return an explicit failure.
    // No gateway call, paid order, capture, or fulfillment can occur in this phase.
    public function unavailable(): JsonResponse
    {
        return response()->json(['message' => 'Live payments are disabled until verified payment processing is implemented.'], 503);
    }
}
