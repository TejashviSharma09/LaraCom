<?php
namespace App\Console\Commands;
use App\Models\PhoneChallenge;
use Illuminate\Console\Command;
final class PrunePhoneChallenges extends Command {
    protected $signature='laracom:prune-phone-challenges {--apply}';
    protected $description='Preview or remove expired OTP challenge records older than one day';
    public function handle(): int {
        $ids=PhoneChallenge::where('expires_at','<',now()->subDay())->orderBy('expires_at')->limit(200)->pluck('id');
        $this->line('Expired challenge records: '.$ids->count());
        if ($this->option('apply')) { PhoneChallenge::whereIn('id',$ids)->where('expires_at','<',now()->subDay())->delete(); }
        return self::SUCCESS;
    }
}
