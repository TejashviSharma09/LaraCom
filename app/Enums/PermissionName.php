<?php

namespace App\Enums;

enum PermissionName: string
{
    case ViewProducts = 'view_products';
    case EditProducts = 'edit_products';
    case AdjustInventory = 'adjust_inventory';
    case ViewOrders = 'view_orders';
    case ExportOrders = 'export_orders';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
