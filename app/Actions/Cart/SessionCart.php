<?php
namespace App\Actions\Cart;

use App\Models\Cart;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SessionCart
{
    const KEY='laracom_guest_cart_token';

    public function peek(Request $request): ?Cart
    {
        $user=$request->user('web');
        if ($user) { return Cart::query()->where('user_id',$user->id)->first(); }
        $token=$request->session()->get(self::KEY);
        return is_string($token) ? Cart::query()->where('guest_hash',hash('sha256',$token))->whereNull('merged_at')->first() : null;
    }

    // Cart lock is held throughout any mutation or quote. Session token never leaves the server.
    public function run(Request $request, callable $callback): mixed
    {
        $user=$request->user('web');
        $token=$request->session()->get(self::KEY);
        if (!$user && (!is_string($token) || Cart::query()->where('guest_hash',hash('sha256',$token))->whereNotNull('merged_at')->exists())) {
            $token=Str::random(64);
            $request->session()->put(self::KEY,$token);
        }
        $hash=is_string($token)?hash('sha256',$token):null;
        $result=DB::transaction(function () use ($user,$hash,$callback) {
            $adjustments=[];
            if ($user) {
                User::query()->lockForUpdate()->findOrFail($user->id);
                $cart=Cart::query()->firstOrCreate(['user_id'=>$user->id]);
                $cart=Cart::query()->lockForUpdate()->findOrFail($cart->id);
                if ($hash) {
                    $guest=Cart::query()->where('guest_hash',$hash)->whereNull('merged_at')->lockForUpdate()->first();
                    if ($guest) {
                        $adjustments=$this->merge($cart,$guest);
                    }
                }
            } else {
                $cart=Cart::query()->firstOrCreate(['guest_hash'=>$hash]);
                $cart=Cart::query()->lockForUpdate()->findOrFail($cart->id);
                abort_if($cart->merged_at!==null,409,'Guest cart has been merged. Refresh your session.');
            }
            return $callback($cart,$adjustments);
        },3);
        if ($user && $hash) { $request->session()->forget(self::KEY); }
        return $result;
    }

    private function merge(Cart $cart, Cart $guest): array
    {
        $adjustments=[];
        foreach ($guest->items()->orderBy('variant_id')->get() as $line) {
            $existing=$cart->items()->where('variant_id',$line->variant_id)->first();
            $variant=ProductVariant::query()->with(['product','inventory'])->find($line->variant_id);
            $old=$existing?->quantity??0;
            $desired=$old+$line->quantity;
            $available=$variant && $variant->active && $variant->product->isVisible() ? ($variant->inventory?->available()??0) : 0;
            $accepted=min(20,$desired,$available);
            if (!$existing && $cart->items()->count()>=50) { $accepted=0; }
            if ($accepted>0) { $cart->items()->updateOrCreate(['variant_id'=>$line->variant_id],['quantity'=>$accepted]); }
            elseif ($existing) { $existing->delete(); }
            if ($accepted!==$desired) { $adjustments[]=['variant_id'=>$line->variant_id,'requested'=>$desired,'accepted'=>$accepted]; }
        }
        $guest->items()->delete();
        // Keep tombstone so an old session capability cannot resurrect the merged cart.
        $guest->forceFill(['merged_at'=>now()])->save();
        return $adjustments;
    }
}
