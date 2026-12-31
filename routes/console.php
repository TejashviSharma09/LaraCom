<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('laracom:reconcile-payments')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('laracom:consume-commerce-outbox')->everyMinute()->withoutOverlapping();
Schedule::command('laracom:process-payment-events')->everyMinute()->withoutOverlapping();
Schedule::command('laracom:expire-checkouts')->everyMinute()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Trusted CLI-only provisioning; never create a public administrator registration flow.
Artisan::command('laracom:create-admin {email}', function (): int {
    $data = [
        'email' => $this->argument('email'),
        'first_name' => $this->ask('First name'),
        'last_name' => $this->ask('Last name'),
        'password' => $this->secret('Password (12+ characters)'),
        'password_confirmation' => $this->secret('Confirm password'),
    ];
    $validated = validator($data, [
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'first_name' => ['required', 'string', 'max:255'],
        'last_name' => ['required', 'string', 'max:255'],
        'password' => ['required', 'string', 'confirmed', new \App\Rules\PasswordByteLimit, \Illuminate\Validation\Rules\Password::min(12)],
    ])->validate();

    if (! $this->confirm('Create this administrator account?', false)) {
        return 1;
    }

    $role = \App\Models\Role::where('system_key', 'admin')->firstOrFail();
    $user = \App\Models\User::create([
        'email' => $validated['email'],
        'first_name' => $validated['first_name'],
        'last_name' => $validated['last_name'],
        'password' => \Illuminate\Support\Facades\Hash::make($validated['password']),
        'role_id' => $role->id,
    ]);
    event(new \Illuminate\Auth\Events\Registered($user));
    $this->info('Administrator created. Sign in and verify the email before accessing the dashboard.');

    return 0;
})->purpose('Provision an administrator from a trusted shell');
