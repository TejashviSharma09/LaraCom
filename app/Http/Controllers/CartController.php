<?php
namespace App\Http\Controllers;
use App\Actions\Cart\SessionCart;
use App\Contracts\CartPricing;
use App\DTOs\CartItem;
use App\Models\Cart;
use App\Models\ProductVariant;
use App\Services\CartEstimate;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function show(Request $request, SessionCart $session)
    {
        $cart=$session->peek($request);
        return $cart ? $this->response($cart,[]) : response()->json(['data'=>['items'=>[]],'merge_adjustments'=>[]]);
    }
    public function merge(Request $request, SessionCart $session)
    {
        return $session->run($request,fn(Cart $cart,array $adjustments)=>$this->response($cart,$adjustments));
    }
    public function put(Request $request, int $variant, SessionCart $session, CartPricing $pricing)
    {
        $data=$request->validate(['quantity'=>['required','integer','between:1,20']]);
        return $session->run($request,function(Cart $cart,array $adjustments) use($variant,$data,$pricing) {
            $pricing->quote([new CartItem(null,(int)$data['quantity'],$variant)]);
            abort_if(!$cart->items()->where('variant_id',$variant)->exists() && $cart->items()->count()>=50,422,'Cart line limit reached.');
            $cart->items()->updateOrCreate(['variant_id'=>$variant],['quantity'=>$data['quantity']]);
            return $this->response($cart,$adjustments);
        });
    }
    public function remove(Request $request,int $variant,SessionCart $session)
    {
        return $session->run($request,function(Cart $cart,array $adjustments)use($variant){
            $cart->items()->where('variant_id',$variant)->delete();
            return $this->response($cart,$adjustments);
        });
    }
    public function quote(Request $request,SessionCart $session,CartPricing $pricing,CartEstimate $estimate)
    {
        $data=$request->validate(['coupon'=>['nullable','string','max:40'],'shipping_method'=>['required','string','max:32']]);
        return $session->run($request,function(Cart $cart,array $adjustments)use($pricing,$estimate,$data){
            $items=$cart->items()->orderBy('variant_id')->get()->map(fn($i)=>new CartItem(null,$i->quantity,$i->variant_id))->all();
            return response()->json(['data'=>$estimate->estimate($pricing->quote($items),$data['coupon']??null,$data['shipping_method']),'merge_adjustments'=>$adjustments]);
        });
    }
    private function response(Cart $cart,array $adjustments)
    {
        return response()->json(['data'=>['items'=>$cart->items()->orderBy('variant_id')->get(['variant_id','quantity'])],'merge_adjustments'=>$adjustments]);
    }
}
