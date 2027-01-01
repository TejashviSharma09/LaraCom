<?php

namespace App\Actions\Auth;

use App\Domain\RecordDomainEvent;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CreateRegisteredUser
{
    // Call only after existing request/role/provider validation.
    public function __invoke(array $attributes): User
    {
        return DB::transaction(function () use ($attributes): User {
            $user = User::create($attributes);
            app(RecordDomainEvent::class)->registered($user->id);
            $id = $user->id;
            DB::afterCommit(static function () use ($id): void {
                // Preserve Laravel's verification workflow without sending before outer commit.
                // Failure does not undo registration; the existing resend endpoint remains available.
                try {
                    $user = User::find($id);
                    if ($user) {
                        event(new Registered($user));
                    }
                } catch (Throwable $exception) {
                    Log::warning('Registration verification notification failed', ['user_id' => $id, 'type' => $exception::class]);
                }
            });
            return $user;
        }, 3);
    }
}
