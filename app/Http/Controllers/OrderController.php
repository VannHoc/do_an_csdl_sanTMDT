<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderPlacementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $buyer = $request->user();
        abort_unless($buyer, 401);

        return response()->json(Order::query()->where('buyer_id', $buyer->id)
            ->with(['payment', 'subOrders.shop:id,name', 'subOrders.items.variant:id,sku,name', 'subOrders.items.review'])
            ->orderByDesc('id')->paginate(20));
    }

    /** Create the parent order and per-shop sub-orders from the buyer's current cart (UC04). */
    public function store(Request $request, OrderPlacementService $orders): JsonResponse
    {
        $buyer = $request->user();
        abort_unless($buyer, 401, 'Bạn cần đăng nhập.');
        abort_if($buyer->locked_at !== null, 403, 'Tài khoản đang bị khóa.');

        $data = $request->validate([
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'receiver_name' => ['required', 'string', 'max:255'],
            'receiver_phone' => ['required', 'string', 'regex:/^[0-9]{10,11}$/'],
            'receiver_address' => ['required', 'string', 'max:500'],
            'expected_prices' => ['required', 'array', 'min:1'],
            'expected_prices.*.variant_id' => ['required', 'integer', 'distinct'],
            'expected_prices.*.price' => ['required', 'integer', 'min:1'],
        ]);

        // The procedure manages its own transaction and rollback. Do not wrap this call.
        $orderId = $orders->place(
            (int) $buyer->id,
            $data['coupon_code'] ?? null,
            $data['receiver_name'],
            $data['receiver_phone'],
            $data['receiver_address'],
            $data['expected_prices'],
        );

        $order = Order::query()
            ->where('buyer_id', $buyer->id)
            ->with(['subOrders.shop:id,name', 'subOrders.items.variant:id,sku,name'])
            ->findOrFail($orderId);

        return response()->json($order, 201);
    }
}
