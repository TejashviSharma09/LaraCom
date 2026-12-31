<?php

namespace App\Payments;

final class SandboxGuard
{
    public static function enabled(): bool
    {
        return app()->environment(['local', 'testing'])
            && config('checkout.atomic_sandbox') === true
            && config('checkout.phase2_test_rules') === true
            && config('payments.sandbox_enabled') === true;
    }

    public static function requireEnabled(): void
    {
        abort_unless(self::enabled(), 503, 'Sandbox gateway operations disabled.');
    }
}
