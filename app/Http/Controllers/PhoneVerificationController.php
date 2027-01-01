<?php
namespace App\Http\Controllers;
use App\Services\Notifications\PhoneVerification;
use Illuminate\Http\Request;
final class PhoneVerificationController extends Controller {
    public function start(Request $request,PhoneVerification $service) {
        $data=$request->validate(['phone'=>['required','string','regex:/^\+[1-9][0-9]{7,14}$/D'],'consent'=>'required|accepted']);
        return response()->json(['data'=>['challenge_id'=>$service->start($request->user(),$data['phone'])],'message'=>'If available, verification is being sent.'],202);
    }
    public function verify(Request $request,PhoneVerification $service) {
        $data=$request->validate(['challenge_id'=>'required|uuid','code'=>['required','string','regex:/^[0-9]{6}$/D']]);
        abort_unless($service->verify($request->user(),$data['challenge_id'],$data['code']),422,'Invalid or expired code.');
        return response()->json(['verified'=>true]);
    }
    public function preference(Request $request,PhoneVerification $service) {
        $data=$request->validate(['opt_in'=>'required|boolean']);
        $service->preference($request->user(),(bool)$data['opt_in']);
        return response()->json(['opt_in'=>(bool)$data['opt_in']]);
    }
}
