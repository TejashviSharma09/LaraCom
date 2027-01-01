<?php
namespace App\Services\Settings;
final class SettingDefinitions {
    public const ITEMS=[
        'store.name'=>['type'=>'string','default'=>'LaraCom','public'=>true],
        'store.locale'=>['type'=>'locale','default'=>'en','public'=>true],
        'catalog.low_stock_threshold'=>['type'=>'integer','default'=>5,'public'=>false],
        'notifications.email_enabled'=>['type'=>'boolean','default'=>false,'public'=>false],
        'notifications.whatsapp_enabled'=>['type'=>'boolean','default'=>false,'public'=>false],
    ];
    public static function valid(string $key,mixed $value): bool {
        return match(self::ITEMS[$key]['type']??null) {
            'string'=>is_string($value) && trim($value)!=='' && mb_strlen($value)<=100,
            'locale'=>is_string($value) && in_array($value,['en','hi','fr'],true),
            'integer'=>is_int($value) && $value>=0 && $value<=1000000000,
            'boolean'=>is_bool($value),
            default=>false,
        };
    }
}
