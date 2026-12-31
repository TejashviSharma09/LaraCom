<?php
namespace App\Http\Controllers;
use App\Models\Coupon;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CouponController extends Controller
{
    public function store(Request $request)
    {
        Gate::authorize('create',Product::class);
        $data=$request->validate(['code'=>['required','regex:/^[A-Z0-9-]+$/D','max:40','unique:coupons,code'],'kind'=>['required','in:fixed,percent'],
            'value'=>['required','integer','between:1,99999999'],'minimum_minor'=>['sometimes','integer','between:0,99999999'],
            'usage_limit'=>['nullable','integer','min:1','max:1000000'],'starts_at'=>['required','date'],'ends_at'=>['required','date','after:starts_at']]);
        if ($data['kind']==='percent' && $data['value']>10000) { throw ValidationException::withMessages(['value'=>'Basis points must be at most 10000.']); }
        return response()->json(Coupon::create($data+['currency'=>'USD']),201);
    }
    public function index() { Gate::authorize('create',Product::class);return Coupon::orderByDesc('id')->paginate(30); }
    public function archive(Coupon $coupon) { Gate::authorize('create',Product::class);$coupon->update(['active'=>false]);return response()->noContent(); }
}
