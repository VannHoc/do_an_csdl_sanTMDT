<?php

namespace App\Http\Controllers;

use App\Models\SubOrder;
use App\Services\SubOrderCancellationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubOrderController extends Controller
{
    public function sellerIndex(Request $request): JsonResponse
    {
        $seller = $request->user();
        abort_unless($seller, 401);
        $shop = $seller->shop;
        abort_unless($shop, 403, 'Tài khoản chưa có gian hàng.');

        return response()->json(SubOrder::query()->where('shop_id', $shop->id)
            ->with(['order:id,buyer_id,receiver_name,receiver_phone,receiver_address,created_at', 'items.variant:id,sku,name'])
            ->orderByDesc('id')->paginate(30));
    }

    /** Buyer cancellation is delegated to the transaction-owning stored procedure (UC06). */
    public function cancel(Request $request, int $subOrder, SubOrderCancellationService $cancellations): JsonResponse
    {
        $buyer = $request->user();
        abort_unless($buyer, 401, 'Bạn cần đăng nhập.');
        abort_if($buyer->locked_at !== null, 403, 'Tài khoản đang bị khóa.');

        $owned = SubOrder::query()
            ->whereKey($subOrder)
            ->whereHas('order', fn ($query) => $query->where('buyer_id', $buyer->id))
            ->exists();
        abort_unless($owned, 404, 'Không tìm thấy đơn con.');

        $cancellations->cancel($subOrder, (int) $buyer->id);

        return response()->json(SubOrder::query()->with('items')->findOrFail($subOrder));
    }

    /** Seller handoff: cho_xu_ly -> dang_giao (Q08). */
    public function ship(Request $request, int $subOrder): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor, 401, 'Bạn cần đăng nhập.');
        abort_if($actor->locked_at !== null, 403, 'Tài khoản đang bị khóa.');

        $updated = $this->changeStatus($subOrder, (int) $actor->id, function (SubOrder $order) use ($actor): void {
            abort_unless($actor->shop && (int) $actor->shop->id === (int) $order->shop_id, 404, 'Không tìm thấy đơn của gian hàng.');
            abort_unless($order->status === 'cho_xu_ly', 422, 'Chỉ đơn đã thanh toán mới được bàn giao.');
            $order->status = 'dang_giao';
        });

        return response()->json($updated);
    }

    /** Buyer receipt confirmation: dang_giao -> da_nhan (Q08, Q09). */
    public function receive(Request $request, int $subOrder): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor, 401, 'Bạn cần đăng nhập.');
        abort_if($actor->locked_at !== null, 403, 'Tài khoản đang bị khóa.');

        $updated = $this->changeStatus($subOrder, (int) $actor->id, function (SubOrder $order) use ($actor): void {
            abort_unless((int) $order->order->buyer_id === (int) $actor->id, 404, 'Không tìm thấy đơn hàng.');
            abort_unless($order->status === 'dang_giao', 422, 'Chỉ đơn đang giao mới xác nhận đã nhận được.');
            $order->status = 'da_nhan';
            $order->completed_at = now();
        });

        return response()->json($updated);
    }

    private function changeStatus(int $subOrderId, int $actorId, callable $change): SubOrder
    {
        try {
            return DB::transaction(function () use ($subOrderId, $actorId, $change): SubOrder {
                $order = SubOrder::query()->with('order')->lockForUpdate()->findOrFail($subOrderId);
                $change($order);
                DB::statement('SET @app_user_id = ?', [$actorId]);
                $order->save();

                return $order->fresh();
            });
        } finally {
            DB::statement('SET @app_user_id = NULL');
        }
    }
}
