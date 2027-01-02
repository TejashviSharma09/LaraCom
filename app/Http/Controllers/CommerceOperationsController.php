<?php
namespace App\Http\Controllers;

use App\Actions\Payments\{CancelUnstartedCheckout,FulfillSandboxOrder,ManageRefund};
use App\Enums\PermissionName;
use App\Models\Order;
use Illuminate\Http\{JsonResponse,Request};

class CommerceOperationsController extends Controller
{
    public function refund(Request $request,int $order,ManageRefund $refunds): JsonResponse
    {
        abort_unless($request->user()->hasAccess(PermissionName::ManageRefunds),403);
        $data=$request->validate(['operation_key'=>'required|uuid','amount_minor'=>'required|integer|min:1','reason'=>'required|string|max:200']);
        $row=$refunds->create($request->user(),$order,strtolower($data['operation_key']),(int)$data['amount_minor'],$data['reason']);
        return response()->json(['data'=>['reference'=>$row->reference,'amount_minor'=>$row->amount_minor,'currency'=>$row->currency,'status'=>$row->status]],in_array($row->status,['submitting','pending','uncertain'],true)?202:200);
    }
    public function cancel(Request $request,int $order,CancelUnstartedCheckout $cancel): JsonResponse
    {
        return response()->json(['data'=>['status'=>$cancel($request->user(),$order)->status->value]]);
    }
    public function fulfill(Request $request,int $order,FulfillSandboxOrder $fulfill): JsonResponse
    {
        return response()->json(['data'=>['status'=>$fulfill($request->user(),$order)->status]]);
    }
    public function status(Request $request,int $order): JsonResponse
    {
        $row=Order::query()->where('user_id',$request->user()->id)->findOrFail($order);
        $attempt=$row->paymentAttempt()->firstOrFail();
        $refunds=$attempt->refunds()->select('reference','amount_minor','currency','status')->orderBy('id')->get();
        $fulfillment = \Illuminate\Support\Facades\DB::table('order_fulfillments')->where('order_id', $row->id)->first(['status', 'fulfilled_at']);
        return response()->json(['data'=>['fulfillment_status'=>$fulfillment?->status,'fulfilled_at'=>$fulfillment?->fulfilled_at,'status'=>$row->status->value,'payment_status'=>$attempt->status->value,'refunds'=>$refunds,'environment'=>$attempt->environment]],200)->header('Cache-Control','no-store');
    }
}
