<?php

namespace App\Actions\Checkout;

use App\Contracts\CartPricing;
use App\DTOs\PendingOrderData;
use App\Enums\OrderStatus;
use App\Exceptions\CheckoutConflict;
use App\Models\Order;
use App\Models\User;
use App\Services\MinorMoney;
use Illuminate\Support\Facades\DB;

final class CreatePendingOrder
{
    public function __construct(private readonly CartPricing $pricing) {}

    public function __invoke(User $user, PendingOrderData $data): Order
    {
        return DB::transaction(function () use ($user, $data): Order {
            // Serialize draft creation for this customer and keep payment gateways out of transactions.
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($owner->hasVerifiedEmail(), 403);
            $fingerprint = $data->fingerprint();
            $existing = $owner->orders()->where('checkout_key', $data->checkoutKey)->first();
            if ($existing) {
                if (! hash_equals((string) $existing->checkout_fingerprint, $fingerprint)) {
                    throw new CheckoutConflict('Checkout key was already used for a different order.');
                }

                return $existing->load('orderItems');
            }

            $quote = $this->pricing->quote($data->items, lockProducts: true);
            $order = Order::create([
                'user_id' => $owner->id,
                'first_name' => $data->firstName,
                'last_name' => $data->lastName,
                'email' => $owner->email,
                'shipping_address' => $data->shippingAddress,
                'currency' => $quote->currency,
                'status' => OrderStatus::PendingPayment,
                'total_minor' => $quote->totalMinor(),
                'checkout_key' => $data->checkoutKey,
                'checkout_fingerprint' => $fingerprint,
            ]);

            foreach ($quote->lines as $line) {
                $order->orderItems()->create([
                    'product_id' => $line->productId,
                    'variant_id' => $line->variantId,
                    'sku_snapshot' => $line->sku,
                    'product_title' => $line->title,
                    'price' => MinorMoney::toDecimal($line->unitPriceMinor),
                    'unit_price_minor' => $line->unitPriceMinor,
                    'quantity' => $line->quantity,
                ]);
            }

            return $order->load('orderItems');
        }, 3);
    }
}
