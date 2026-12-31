<?php

namespace App\Actions\Checkout;

use App\Actions\Inventory\ReservationService;
use App\Contracts\CartPricing;
use App\DTOs\AtomicCheckoutData;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Exceptions\CheckoutConflict;
use App\Exceptions\InvalidCart;
use App\Models\Order;
use App\Models\User;
use App\Services\CartEstimate;
use App\Services\MinorMoney;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreateAtomicCheckout
{
    public function __construct(
        private readonly CartPricing $pricing,
        private readonly CartEstimate $estimate,
        private readonly ReservationService $reservations,
    ) {}

    public function __invoke(User $user, AtomicCheckoutData $data): Order
    {
        // Defence in depth: synthetic amounts never enter a live checkout.
        abort_unless(app()->environment(['local', 'testing']) && config('checkout.atomic_sandbox')
            && config('checkout.phase2_test_rules'), 503, 'Atomic sandbox checkout is disabled.');

        return DB::transaction(function () use ($user, $data): Order {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($owner->hasVerifiedEmail(), 403);
            $fingerprint = $data->fingerprint();
            $existing = $owner->orders()->where('checkout_key', $data->key)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals((string) $existing->checkout_fingerprint, $fingerprint)
                    || $existing->checkout_expires_at === null) {
                    throw new CheckoutConflict('Checkout key was already used for a different order.');
                }

                return $existing->load(['orderItems', 'paymentAttempt']);
            }

            // One outstanding atomic order per principal to limit stock hoarding.
            if ($owner->orders()->where('status', OrderStatus::PendingPayment->value)->whereNotNull('checkout_expires_at')->exists()) {
                throw new CheckoutConflict('An atomic checkout is already outstanding. Wait for expiry processing.');
            }

            foreach ($data->items as $item) {
                if ($item->variantId === null || $item->productId !== null) {
                    throw new InvalidCart('Explicit variants are required.');
                }
            }

            $address = $data->addressId !== null
                ? $owner->addresses()->lockForUpdate()->findOrFail($data->addressId)->snapshot()
                : $data->shippingAddress;
            // Only explicitly published, active, stocked variants. Lock product -> variant -> inventory.
            $quote = $this->pricing->quote($data->items, lockProducts: true, publishedOnly: true);
            $snapshot = $this->estimate->estimate($quote, null, $data->shippingMethod);
            abort_unless($snapshot['tax_status'] === 'synthetic_test_only' && $snapshot['payable'] === false, 503);
            $snapshot['shipping_method'] = $data->shippingMethod;
            $expiresAt = now()->addMinutes(15);

            $order = $owner->orders()->create([
                'first_name' => $data->firstName,
                'last_name' => $data->lastName,
                'email' => $owner->email,
                'shipping_address' => $address,
                'currency' => $quote->currency,
                'status' => OrderStatus::PendingPayment,
                'total_minor' => $snapshot['total_minor'],
                'checkout_key' => $data->key,
                'checkout_fingerprint' => $fingerprint,
                'checkout_expires_at' => $expiresAt,
            ]);

            foreach ($quote->lines as $line) {
                $order->orderItems()->create([
                    'product_id' => $line->productId, 'variant_id' => $line->variantId,
                    'sku_snapshot' => $line->sku, 'product_title' => $line->title,
                    'price' => MinorMoney::toDecimal($line->unitPriceMinor),
                    'unit_price_minor' => $line->unitPriceMinor, 'quantity' => $line->quantity,
                ]);
            }

            // Data is normalized by ascending variant ID; all inventory locks already held.
            foreach ($quote->lines as $line) {
                $this->reservations->hold($order, $line->variantId, $line->quantity, $expiresAt);
            }

            $order->paymentAttempt()->create([
                'reference' => (string) Str::uuid(), 'gateway' => $data->gateway,
                'environment' => 'sandbox', 'status' => PaymentAttemptStatus::Created,
                'amount_minor' => $snapshot['total_minor'], 'currency' => $quote->currency,
                'pricing_snapshot' => $snapshot,
            ]);

            return $order->load(['orderItems', 'paymentAttempt']);
        }, 3);
    }
}
