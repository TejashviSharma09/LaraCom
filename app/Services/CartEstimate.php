<?php
namespace App\Services;
use App\Contracts\CartEstimateRules;
use App\DTOs\CartQuote;
use App\Models\Coupon;
use Illuminate\Validation\ValidationException;

final class CartEstimate
{
    public function __construct(private CartEstimateRules $rules) {}
    public function estimate(CartQuote $quote, ?string $code, string $method): array
    {
        $subtotal=$quote->totalMinor();$discount=0;
        if ($code!==null) {
            $coupon=Coupon::query()->where('code',strtoupper($code))->first();
            if (!$coupon || !$coupon->active || $coupon->currency!==$quote->currency || now()->lt($coupon->starts_at)
                || now()->gte($coupon->ends_at) || $subtotal<$coupon->minimum_minor || ($coupon->usage_limit!==null && $coupon->redeemed_count >= $coupon->usage_limit)
                || !in_array($coupon->kind,['fixed','percent'],true) || $coupon->value<1 || ($coupon->kind==='percent' && $coupon->value>10000)) {
                throw ValidationException::withMessages(['coupon'=>'Coupon is not eligible.']);
            }
            $discount=$coupon->kind==='fixed'?min($subtotal,$coupon->value):intdiv($subtotal*$coupon->value,10000);
        }
        $rule=$this->rules->forMethod($method);
        $remaining=$discount;$tax=0;$lines=[];
        foreach ($quote->lines as $line) {
            $base=$line->totalMinor();
            // Deterministic sequential allocation; cart lines are sorted by variant ID.
            $lineDiscount=min($base,$remaining);
            $remaining-=$lineDiscount;
            $lineTax=intdiv(($base-$lineDiscount)*$rule['tax_basis_points']+5000,10000);
            $tax+=$lineTax;
            $lines[]=$line->toArray()+['discount_minor'=>$lineDiscount,'tax_minor'=>$lineTax,'line_total_minor'=>$base-$lineDiscount+$lineTax];
        }
        return ['currency'=>$quote->currency,'items'=>$lines,'subtotal_minor'=>$subtotal,'discount_minor'=>$discount,
            'tax_minor'=>$tax,'shipping_minor'=>$rule['shipping_minor'],'total_minor'=>$subtotal-$discount+$tax+$rule['shipping_minor'],
            'rule_version'=>$rule['version'],'tax_status'=>$rule['tax_status'],'payable'=>false];
    }
}
