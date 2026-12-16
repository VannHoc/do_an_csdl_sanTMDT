<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentSimulationService
{
    /** Handle the one payment result for an entire order, atomically and idempotently. */
    public function process(int $orderId, int $buyerId, string $result): object
    {
        try {
            return DB::transaction(function () use ($orderId, $buyerId, $result): object {
                // Match the cancellation procedure's lock order: sub-orders, then parent order.
                $subOrders = DB::table('sub_orders')->where('order_id', $orderId)->orderBy('id')->lockForUpdate()->get();
                $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
                if (!$order || (int) $order->buyer_id !== $buyerId) {
                    abort(404, 'Không tìm thấy đơn hàng.');
                }

                $existing = DB::table('payments')->where('order_id', $orderId)->first();
                if ($existing) {
                    return (object) ['order_id' => $orderId, 'result' => $existing->result, 'amount' => (int) $existing->amount, 'replayed' => true];
                }

                if ($subOrders->isEmpty() || $subOrders->contains(fn ($subOrder) => $subOrder->status !== 'cho_thanh_toan')) {
                    throw ValidationException::withMessages(['order' => 'Đơn không còn ở trạng thái chờ thanh toán.']);
                }

                $subtotal = (int) DB::table('order_items as oi')
                    ->join('sub_orders as so', 'so.id', '=', 'oi.sub_order_id')
                    ->where('so.order_id', $orderId)
                    ->selectRaw('COALESCE(SUM(oi.unit_price * oi.quantity), 0) AS amount')
                    ->value('amount');
                $amount = max(0, $subtotal - (int) $order->discount_amount);

                // A failed payment is cancelled by the system, not by the buyer.
                DB::statement('SET @app_user_id = ?', [$result === 'thanh_cong' ? $buyerId : null]);
                if ($result === 'thanh_cong') {
                    DB::table('payments')->insert([
                        'order_id' => $orderId,
                        'result' => $result,
                        'amount' => $amount,
                        'created_at' => now(),
                    ]);
                    DB::table('sub_orders')->where('order_id', $orderId)->where('status', 'cho_thanh_toan')->update(['status' => 'cho_xu_ly']);
                } else {
                    $lines = DB::table('order_items as oi')
                        ->join('sub_orders as so', 'so.id', '=', 'oi.sub_order_id')
                        ->where('so.order_id', $orderId)
                        ->select('oi.variant_id')
                        ->selectRaw('SUM(oi.quantity) AS quantity')
                        ->groupBy('oi.variant_id')
                        ->orderBy('oi.variant_id')
                        ->get();
                    $variantIds = $lines->pluck('variant_id')->all();
                    if ($variantIds !== []) {
                        $lockedIds = DB::table('product_variants')->whereIn('id', $variantIds)->orderBy('id')->lockForUpdate()->pluck('id')->all();
                        if (count($lockedIds) !== count($variantIds)) {
                            throw ValidationException::withMessages(['order' => 'Không tìm thấy đủ biến thể để hoàn tồn kho.']);
                        }
                        foreach ($lines as $line) {
                            DB::table('product_variants')->where('id', $line->variant_id)->increment('stock', (int) $line->quantity);
                        }
                    }

                    DB::table('payments')->insert([
                        'order_id' => $orderId,
                        'result' => $result,
                        'amount' => $amount,
                        'created_at' => now(),
                    ]);
                    DB::table('sub_orders')->where('order_id', $orderId)->where('status', 'cho_thanh_toan')->update([
                        'status' => 'da_huy',
                        'cancelled_at' => now(),
                    ]);

                    if ($order->coupon_id !== null && $order->coupon_returned_at === null) {
                        DB::table('coupons')->where('id', $order->coupon_id)->lockForUpdate()->first();
                        DB::table('coupons')->where('id', $order->coupon_id)->decrement('used_count');
                        DB::table('orders')->where('id', $orderId)->whereNull('coupon_returned_at')->update(['coupon_returned_at' => now()]);
                    }
                }

                return (object) ['order_id' => $orderId, 'result' => $result, 'amount' => $amount, 'replayed' => false];
            }, attempts: 3);
        } finally {
            DB::statement('SET @app_user_id = NULL');
        }
    }
}
