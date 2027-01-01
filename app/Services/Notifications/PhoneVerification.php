<?php
namespace App\Services\Notifications;
use App\Contracts\PhoneTransport;
use App\Models\{PhoneChallenge,User,VerifiedPhone};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class PhoneVerification {
    public function __construct(private PhoneTransport $transport) {}
    private function key(): string {
        $key=config('commerce_notifications.otp_key');
        abort_unless(DeliveryGuard::enabled() && is_string($key) && strlen($key)>=32,503,'Phone verification unavailable.');
        return $key;
    }
    private function digest(string $id,int $userId,string $recipientHash,string $code,string $key): string {
        return hash_hmac('sha256',implode('|',[$id,$userId,$recipientHash,$code]),$key);
    }
    public function start(User $user,string $phone): string {
        $key=$this->key();abort_unless(DeliveryGuard::phone($phone),503,'Phone verification unavailable.');
        $id=(string)Str::uuid();$code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
        $hash=hash_hmac('sha256',$phone,$key);
        DB::transaction(function() use($user,$phone,$id,$code,$hash,$key) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if(PhoneChallenge::where('user_id',$user->id)->where('created_at','>',now()->subMinute())->exists(),429);
            abort_if(PhoneChallenge::where('user_id',$user->id)->where('created_at','>',now()->subHour())->count()>=5,429);
            PhoneChallenge::where('user_id',$user->id)->whereIn('status',['sending','sent','uncertain'])->update(['status'=>'revoked']);
            PhoneChallenge::create(['id'=>$id,'user_id'=>$user->id,'recipient'=>$phone,'recipient_hash'=>$hash,
                'code_hash'=>$this->digest($id,$user->id,$hash,$code,$key),'status'=>'sending','expires_at'=>now()->addMinutes(5)]);
        },3);
        $status='sent';
        try { $this->transport->otp($phone,$code); }
        catch(\Throwable $e) { $status='uncertain';logger()->warning('OTP delivery uncertain',['challenge_id'=>$id,'type'=>$e::class]); }
        PhoneChallenge::whereKey($id)->where('status','sending')->update(['status'=>$status]);
        return $id;
    }
    public function verify(User $user,string $id,string $code): bool {
        $key=$this->key();
        return DB::transaction(function() use($user,$id,$code,$key) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $row=PhoneChallenge::where('user_id',$user->id)->lockForUpdate()->find($id);
            if (!$row || !in_array($row->status,['sent','uncertain'],true)||$row->expires_at->isPast()||$row->attempts>=5) { return false; }
            $row->increment('attempts');
            if (!hash_equals($row->code_hash,$this->digest($id,$user->id,$row->recipient_hash,$code,$key))) {
                if ($row->attempts>=5) { $row->update(['status'=>'revoked']); }
                return false; // failed attempts commit rather than being rolled back on validation error
            }
            VerifiedPhone::updateOrCreate(['user_id'=>$user->id],['recipient'=>$row->recipient,'verified_at'=>now(),'whatsapp_opted_in_at'=>null]);
            $row->update(['status'=>'consumed','consumed_at'=>now()]);
            return true;
        },3);
    }
    public function preference(User $user,bool $optIn): void {
        DB::transaction(function() use($user,$optIn) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $phone=VerifiedPhone::where('user_id',$user->id)->lockForUpdate()->first();
            abort_unless($phone,409,'Verify phone first.');
            $phone->update(['whatsapp_opted_in_at'=>$optIn?now():null]);
        },3);
    }
}
