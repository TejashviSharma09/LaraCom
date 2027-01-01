<?php
namespace App\Services\Operations;
use Illuminate\Support\Facades\{DB,Schedule};
final class ScheduledOperation {
    public static function register(string $command,string $frequency): void {
        $event=Schedule::command($command)->{$frequency}()->withoutOverlapping();
        if (config('operations.shared_scheduler')) { $event->onOneServer(); }
        $record=static function(bool $success) use($command): void {
            try {
                DB::table('operation_heartbeats')->upsert([['name'=>$command,'last_success_at'=>$success?now():null,'last_failure_at'=>$success?null:now(),'created_at'=>now(),'updated_at'=>now()]],['name'],[$success?'last_success_at':'last_failure_at','updated_at']);
            } catch(\Throwable $e) { logger()->warning('Schedule heartbeat failed',['command'=>$command,'type'=>$e::class]); }
        };
        $event->onSuccess(fn()=>$record(true))->onFailure(fn()=>$record(false));
    }
}
