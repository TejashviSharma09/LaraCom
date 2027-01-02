<?php

namespace App\Http\Controllers;

use App\Actions\Checkout\CreatePendingOrder;
use App\DTOs\PendingOrderData;
use App\Enums\PermissionName;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use App\Enums\OrderStatus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);
        $query = Order::with('orderItems')->orderByDesc('id');
        if (! $request->user()->hasAccess(PermissionName::ViewOrders)) {
            $query->where('user_id', $request->user()->id);
        }

        $filters = $request->validate(['status'=>['sometimes',Rule::enum(OrderStatus::class)],'page'=>['sometimes','integer','between:1,1000']]);
        if (isset($filters['status'])) { $query->where('status', $filters['status']); }
        return OrderResource::collection($query->paginate(15)->withQueryString());
    }

    public function mine(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);

        return OrderResource::collection($request->user()->orders()->with('orderItems')->orderByDesc('id')->paginate(15));
    }

    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return new OrderResource($order->load('orderItems'));
    }

    public function store(StoreOrderRequest $request, CreatePendingOrder $create): Response
    {
        $data = $request->validated();
        if (isset($data['address_id'])) {
            $data['shipping_address'] = $request->user()->addresses()->findOrFail($data['address_id'])->snapshot();
        }
        $order = $create($request->user(), PendingOrderData::fromArray($data));

        return (new OrderResource($order))->response()->setStatusCode($order->wasRecentlyCreated ? 201 : 200);
    }

    public function exportCsv(): StreamedResponse
    {
        Gate::authorize('export', Order::class);

        return response()->streamDownload(function (): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['ID', 'Status', 'Name', 'Email', 'Currency', 'Product', 'Unit price', 'Quantity'], ',', '"', '');
            Order::with('orderItems')->chunkById(200, function ($orders) use ($file): void {
                foreach ($orders as $order) {
                    foreach ($order->orderItems as $item) {
                        fputcsv($file, [
                            $order->id, $order->status->value, $this->csvCell($order->name),
                            $this->csvCell($order->email), $order->currency,
                            $this->csvCell($item->product_title), $item->price, $item->quantity,
                        ], ',', '"', '');
                    }
                }
            });
            fclose($file);
        }, 'orders.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private function csvCell(string $value): string
    {
        return preg_match('/^[\s\x00-\x1f]*[=+\-@]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }
}
