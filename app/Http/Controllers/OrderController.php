<?php

namespace App\Http\Controllers;

use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function index() {
        \Gate::authorize("view", "orders");
        return OrderResource::collection(Order::paginate(10));
    }

    public function show($id) {
        \Gate::authorize("view", "orders");
        $order = Order::findorFail($id); 

        return new OrderResource($order);
    }

    public function store(Request $request) {

        // @Todo add gate here. 

        $validated = $request->validate([
            'first_name'         => 'required|string|max:100',
            'last_name'          => 'required|string|max:100',
            'email'              => 'required|email',
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.title'      => 'required|string',
            'items.*.price'      => 'required|numeric|min:0',
            'items.*.quantity'   => 'required|integer|min:1',
        ]);

        $order = DB::transaction(function () use ($validated) {
            $newOrder = Order::create([
                'first_name' => $validated['first_name'],
                'last_name'  => $validated['last_name'],
                'email'      => $validated['email'],
            ]);

            foreach ($validated['items'] as $item) {
                OrderItem::create([
                    'order_id'      => $newOrder->id,
                    'product_title' => $item['title'],
                    'price'         => $item['price'],
                    'quantity'      => $item['quantity'],
                ]);
            }

            return $newOrder->load('orderItems');
        });

        return response()->json([
            'message' => 'Order created successfully',
            'data'    => new OrderResource($order),
        ], 201);
    }

    public function export_csv() {
        \Gate::authorize("view", "orders");
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="orders.csv"',
            'Cache-Control'       => 'no-store, no-cache, must-revalidate',
            'Pragma'              => 'no-cache',
            'Expires'             => '0',
        ];

        $callback = function() {
            $orders = Order::all();
            $file = fopen("php://output", "w");

            fputcsv($file, ["ID", "Name", "Email", "Product Title", "Price", "Quantity"]);

            foreach( $orders as $order ) {
                fputcsv($file, [$order->id, $order->name, $order->email, "", "", ""]);
                
                foreach($order->orderItems as $item) {
                    fputcsv($file, ["", "", "", $item->product_title, $item->price, $item->quantity]);
                }
            }
        };

        return response()->stream($callback, 200, $headers);
    }
}
