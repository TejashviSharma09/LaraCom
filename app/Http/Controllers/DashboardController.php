<?php

namespace App\Http\Controllers;

use App\Http\Resources\ChartResource;
use App\Models\Order;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function chart() {
        \Gate::authorize("view", "orders");

        $ordersDetails = Order::query()
            ->join("order_items", "orders.id", "order_items.order_id")
            // ->selectRaw("DATE_FORMAT(orders.created_at, '%Y-%M-%D') as 'Order Date', sum(order_items.quantity*order_items.price) as 'Order Gross Revenue'")
            ->selectRaw("strftime('%Y-%m-%d', orders.created_at) as 'Order Date', sum(order_items.quantity*order_items.price) as 'Order Gross Revenue'")
            ->groupBy("Order Date")
            ->orderBy("Order Date", "desc")
            ->get();

        return ChartResource::collection($ordersDetails);
    }
}
