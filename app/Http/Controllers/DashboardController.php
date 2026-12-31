<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Resources\ChartResource;
use App\Models\Order;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function chart(): AnonymousResourceCollection
    {
        Gate::authorize('view-revenue');

        $rows = Order::query()
            ->where('status', OrderStatus::Paid->value)
            ->whereDoesntHave('paymentAttempt',fn($q)=>$q->where('environment','sandbox'))
            ->where('currency', config('checkout.currency'))
            ->whereNotNull('total_minor')
            ->selectRaw('DATE(created_at) AS order_date, SUM(total_minor) AS gross_minor')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('order_date', 'desc')
            ->get();

        return ChartResource::collection($rows);
    }
}
