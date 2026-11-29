<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;

use Illuminate\Http\Request;
use Stripe\StripeClient;
use Illuminate\Support\Facades\DB;
use Srmklive\PayPal\Services\PayPal as PayPalClient;
use Razorpay\Api\Api as RazorpayClient;

class PaymentController extends Controller
{
    // 1. STRIPE: Create PaymentIntent for React Stripe.js
    public function createStripeIntent(Request $request)
    {
        $request->validate(['amount' => 'required|numeric|min:1']);
        $stripe = new StripeClient(env('STRIPE_SECRET'));

        $intent = $stripe->paymentIntents->create([
            'amount' => (int) ($request->amount * 100), // Convert to cents/paise
            'currency' => $request->get('currency', 'usd'),
            'automatic_payment_methods' => ['enabled' => true],
        ]);

        return response()->json(['clientSecret' => $intent->client_secret]);
    }

    // Helper: Calculate true total from DB so users can't tamper with prices
    private function calculateCartTotal(array $items): float
    {
        $total = 0;
        foreach ($items as $item) {
            $product = Product::findOrFail($item['product_id']);
            $total += ((float) $product->price) * ((int) $item['quantity']);
        }
        return round($total, 2);
    }

    // Helper: Persist verified order to database
    private function recordOrder(array $shipping, array $items): Order
    {
        return DB::transaction(function () use ($shipping, $items) {
            $order = Order::create([
                'first_name' => $shipping['first_name'],
                'last_name'  => $shipping['last_name'],
                'email'      => $shipping['email'],
            ]);

            foreach ($items as $item) {
                $product = Product::findOrFail($item['product_id']);
                OrderItem::create([
                    'order_id'      => $order->id,
                    'product_title' => $product->title,
                    'price'         => $product->price,
                    'quantity'      => (int) $item['quantity'],
                ]);
            }

            return $order;
        });
    }

    // ==========================================
    // 2. RAZORPAY: Create Order & Verify Payment
    // ==========================================
    public function createRazorpayOrder(Request $request)
    {
        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity'   => 'required|integer|min:1',
        ]);

        $amount = $this->calculateCartTotal($request->items);
        $api = new RazorpayClient(config('services.razorpay.key'), config('services.razorpay.secret'));

        $rzpOrder = $api->order->create([
            'receipt'         => 'rcpt_' . uniqid(),
            'amount'          => (int) round($amount * 100), // In paise/cents
            'currency'        => $request->get('currency', 'INR'),
            'payment_capture' => 1,
        ]);

        return response()->json([
            'order_id' => $rzpOrder['id'],
            'amount'   => $rzpOrder['amount'],
            'currency' => $rzpOrder['currency'],
            'key'      => config('services.razorpay.key'),
        ]);
    }

    public function verifyRazorpaySignature(Request $request)
    {
        $request->validate([
            'razorpay_order_id'   => 'required|string',
            'razorpay_payment_id' => 'required|string',
            'razorpay_signature'  => 'required|string',
            'shipping'            => 'required|array',
            'items'               => 'required|array|min:1',
        ]);

        $api = new RazorpayClient(config('services.razorpay.key'), config('services.razorpay.secret'));

        // Throws SignatureVerificationError if tampered
        $api->utility->verifyPaymentSignature([
            'razorpay_order_id'   => $request->razorpay_order_id,
            'razorpay_payment_id' => $request->razorpay_payment_id,
            'razorpay_signature'  => $request->razorpay_signature,
        ]);

        $order = $this->recordOrder($request->shipping, $request->items);

        return response()->json([
            'status'    => 'Payment verified',
            'order_id'  => $order->id,
            'reference' => $request->razorpay_payment_id,
        ]);
    }

    // ==========================================
    // 3. PAYPAL: Create Order & Capture Order
    // ==========================================
    public function createPaypalOrder(Request $request)
    {
        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity'   => 'required|integer|min:1',
        ]);

        $amount = $this->calculateCartTotal($request->items);

        $provider = new PayPalClient;
        $provider->setApiCredentials(config('paypal'));
        $provider->getAccessToken();

        $response = $provider->createOrder([
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'amount' => [
                    'currency_code' => 'USD',
                    'value'         => number_format($amount, 2, '.', ''),
                ],
            ]],
        ]);

        return response()->json($response);
    }

    public function capturePaypalOrder(Request $request)
    {
        $request->validate([
            'order_id' => 'required|string',
            'shipping' => 'required|array',
            'items'    => 'required|array|min:1',
        ]);

        $provider = new PayPalClient;
        $provider->setApiCredentials(config('paypal'));
        $provider->getAccessToken();

        $result = $provider->capturePaymentOrder($request->order_id);

        if (($result['status'] ?? '') === 'COMPLETED') {
            $order = $this->recordOrder($request->shipping, $request->items);
            return response()->json([
                'status'    => 'COMPLETED',
                'order_id'  => $order->id,
                'reference' => $result['id'],
            ]);
        }

        return response()->json(['message' => 'PayPal payment not completed'], 422);
    }
}