<?php
namespace App\Services\Notifications;
final class DeliveryGuard {
    public static function enabled(): bool {return app()->environment(['local','testing']) && config('commerce_notifications.enabled')===true;}
    public static function phone(string $phone): bool {return self::enabled() && in_array($phone,config('commerce_notifications.test_phones',[]),true);}
    public static function email(string $email): bool {return self::enabled() && in_array(strtolower($email),array_map('strtolower',config('commerce_notifications.test_emails',[])),true);}
}
