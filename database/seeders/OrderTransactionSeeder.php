<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OrderTransactionSeeder extends Seeder
{
    /**
     * Sinh 15.000 đơn tổng, 35.000 đơn con (BR06), ~13.500 thanh toán,
     * 105.000 dòng hàng (BR07), ~36.000 đánh giá (BR09) và >100.000 nhật ký trạng thái.
     */
    public function run(): void
    {
        mt_srand(20261217);

        $now = Carbon::now('Asia/Ho_Chi_Minh');

        // Chỉ lấy người dùng thường chưa bị khóa làm người mua mẫu hợp lệ.
        $buyers = DB::table('users')
            ->where('role', 'user')
            ->whereNull('locked_at')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->all();

        // Nạp danh sách gian hàng đã duyệt kèm chủ shop và tối đa các biến thể của shop đó.
        $shops = DB::table('shops')
            ->where('status', 'da_duyet')
            ->orderBy('id')
            ->get(['id', 'owner_id'])
            ->all();

        $variantsByShop = [];
        $allVariants = DB::table('product_variants')
            ->orderBy('id')
            ->get(['id', 'shop_id', 'price'])
            ->all();

        foreach ($allVariants as $v) {
            $variantsByShop[(int) $v->shop_id][] = [
                'id' => (int) $v->id,
                'price' => (int) $v->price,
            ];
        }

        // Lọc các shop có ít nhất 3 biến thể để mỗi đơn con có 3 dòng hàng khác nhau.
        $eligibleShops = [];
        foreach ($shops as $s) {
            $sid = (int) $s->id;
            if (isset($variantsByShop[$sid]) && count($variantsByShop[$sid]) >= 3) {
                $eligibleShops[] = [
                    'id' => $sid,
                    'owner_id' => (int) $s->owner_id,
                ];
            }
        }

        $activeCoupons = DB::table('coupons')
            ->where('id', '<=', 25) // các mã còn hạn & is_active = 1
            ->orderBy('id')
            ->get(['id', 'type', 'value', 'max_discount', 'min_order_amount'])
            ->all();

        $couponUsedCounts = [];
        foreach ($activeCoupons as $cp) {
            $couponUsedCounts[(int) $cp->id] = 0;
        }

        $addresses = [
            '120 Nguyễn Thị Minh Khai, Phường Võ Thị Sáu, Quận 3, TP. Hồ Chí Minh',
            '45 Trần Duy Hưng, Phường Trung Hòa, Quận Cầu Giấy, Hà Nội',
            '88 Bạch Đằng, Phường Hải Châu 1, Quận Hải Châu, Đà Nẵng',
            '215 Đường 30/4, Phường Xuân Khánh, Quận Ninh Kiều, Cần Thơ',
            '19 Lê Văn Việt, Phường Hiệp Phú, TP. Thủ Đức, TP. Hồ Chí Minh',
            '72 Giải Phóng, Phường Phương Mai, Quận Đống Đa, Hà Nội',
        ];
        $phonePrefixes = ['090', '091', '093', '097', '098', '032', '035', '070', '083'];
        $reviewComments = [
            'Sản phẩm đóng gói cẩn thận, đúng mô tả, giao hàng nhanh.',
            'Chất lượng tốt trong tầm giá, shop tư vấn nhiệt tình.',
            'Hàng chuẩn chính hãng, dùng ổn định, sẽ ủng hộ thêm.',
            'Giao đúng mẫu đã chọn, hoàn thiện chắc chắn.',
            'Tạm ổn, giao hơi chậm một chút nhưng hàng nguyên vẹn.',
            null,
        ];

        $buyerCount = count($buyers);
        $shopCount = count($eligibleShops);
        $couponCount = count($activeCoupons);

        $ordersBatch = [];
        $paymentsBatch = [];
        $subOrdersBatch = [];
        $orderItemsBatch = [];
        $reviewsBatch = [];
        $logsBatch = [];

        $nextOrderId = 1;
        $nextPaymentId = 1;
        $nextSubOrderId = 1;
        $nextOrderItemId = 1;

        for ($o = 1; $o <= 15000; $o++) {
            $buyer = $buyers[($o - 1) % $buyerCount];
            $buyerId = (int) $buyer->id;
            $createdAt = $now->copy()->subDays(mt_rand(1, 120))->subMinutes(mt_rand(0, 1400));

            // Chọn 2 hoặc 3 shop khác nhau (1/3 số đơn có 3 shop -> đúng 35.000 đơn con) và tránh shop của chính người mua (BR11).
            $subCount = ($o % 3 === 0) ? 3 : 2;
            $chosenShops = [];
            $shopCursor = ($o * 7) % $shopCount;
            while (count($chosenShops) < $subCount) {
                $candidate = $eligibleShops[$shopCursor % $shopCount];
                $shopCursor++;
                if ($candidate['owner_id'] === $buyerId) {
                    continue;
                }
                if (isset($chosenShops[$candidate['id']])) {
                    continue;
                }
                $chosenShops[$candidate['id']] = $candidate;
            }
            $chosenShops = array_values($chosenShops);

            // Xác định kịch bản trạng thái của lần đặt.
            if ($o <= 1500) {
                $scenario = 'unpaid';
            } elseif ($o <= 3000) {
                $scenario = 'failed';
            } elseif ($o <= 5250) {
                $scenario = 'processing';
            } elseif ($o <= 7500) {
                $scenario = 'shipping';
            } elseif ($o <= 13500) {
                $scenario = 'completed';
            } else {
                $scenario = 'mixed';
            }

            // Tính trước các dòng hàng để xác định tổng tiền hàng cho mã giảm giá và thanh toán.
            $orderSubtotal = 0;
            $subOrderEntries = [];

            foreach ($chosenShops as $sIdx => $shopInfo) {
                $shopId = $shopInfo['id'];
                $shopOwnerId = $shopInfo['owner_id'];
                $shopVariants = $variantsByShop[$shopId];
                $svCount = count($shopVariants);
                $startIdx = ($o + $sIdx) % $svCount;

                $itemsForSub = [];
                for ($k = 0; $k < 3; $k++) {
                    $variant = $shopVariants[($startIdx + $k) % $svCount];
                    $qty = (($o + $k) % 3) + 1;
                    $unitPrice = $variant['price'];
                    $orderSubtotal += $qty * $unitPrice;

                    $itemsForSub[] = [
                        'variant_id' => $variant['id'],
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                    ];
                }

                $subStatus = match ($scenario) {
                    'unpaid' => 'cho_thanh_toan',
                    'failed' => 'da_huy',
                    'processing' => 'cho_xu_ly',
                    'shipping' => 'dang_giao',
                    'completed' => 'da_nhan',
                    'mixed' => match ($sIdx) {
                        0 => 'da_huy',
                        1 => 'da_nhan',
                        default => 'dang_giao',
                    },
                };

                $subOrderEntries[] = [
                    'shop_id' => $shopId,
                    'owner_id' => $shopOwnerId,
                    'status' => $subStatus,
                    'items' => $itemsForSub,
                ];
            }

            // Áp mã giảm giá cho ~30% đơn hàng nếu đủ min_order_amount.
            $couponId = null;
            $discountAmount = 0;
            $couponReturnedAt = null;
            if ($o % 10 < 3 && $couponCount > 0) {
                $cp = $activeCoupons[$o % $couponCount];
                if ($orderSubtotal >= (int) $cp->min_order_amount) {
                    $couponId = (int) $cp->id;
                    if ($cp->type === 'tien_co_dinh') {
                        $discountAmount = min((int) $cp->value, $orderSubtotal);
                    } else {
                        $raw = intdiv($orderSubtotal * (int) $cp->value, 100);
                        $discountAmount = min($raw, (int) $cp->max_discount, $orderSubtotal);
                    }

                    if ($scenario === 'failed') {
                        // Toàn bộ đơn hủy do thanh toán thất bại -> hoàn lượt mã (Q06).
                        $couponReturnedAt = $createdAt->copy()->addMinutes(5)->format('Y-m-d H:i:s');
                    } else {
                        $couponUsedCounts[$couponId]++;
                    }
                }
            }

            $payableAmount = max(0, $orderSubtotal - $discountAmount);
            $phone = $phonePrefixes[$o % count($phonePrefixes)] . str_pad((string) (2000000 + ($o * 37) % 7999999), 7, '0', STR_PAD_LEFT);

            $ordersBatch[] = [
                'id' => $nextOrderId,
                'buyer_id' => $buyerId,
                'coupon_id' => $couponId,
                'discount_amount' => $discountAmount,
                'receiver_name' => $buyer->name,
                'receiver_phone' => substr($phone, 0, 10),
                'receiver_address' => $addresses[$o % count($addresses)],
                'coupon_returned_at' => $couponReturnedAt,
                'created_at' => $createdAt->format('Y-m-d H:i:s'),
            ];

            if ($scenario !== 'unpaid') {
                $paymentsBatch[] = [
                    'id' => $nextPaymentId,
                    'order_id' => $nextOrderId,
                    'result' => ($scenario === 'failed') ? 'that_bai' : 'thanh_cong',
                    'amount' => $payableAmount,
                    'created_at' => $createdAt->copy()->addMinutes(2)->format('Y-m-d H:i:s'),
                ];
                $nextPaymentId++;
            }

            $isPaidSuccess = ! in_array($scenario, ['unpaid', 'failed'], true);

            foreach ($subOrderEntries as $subEntry) {
                $subStatus = $subEntry['status'];
                $completedAt = null;
                $cancelledAt = null;
                $refundedAt = null;

                $t0 = $createdAt->copy();
                $tPay = $createdAt->copy()->addMinutes(2);
                $tShip = $createdAt->copy()->addHours(18);
                $tDone = $createdAt->copy()->addDays(3);
                $tCancel = $createdAt->copy()->addMinutes(15);

                $logsBatch[] = [
                    'sub_order_id' => $nextSubOrderId,
                    'old_status' => null,
                    'new_status' => 'cho_thanh_toan',
                    'changed_by' => $buyerId,
                    'changed_at' => $t0->format('Y-m-d H:i:s'),
                ];

                if ($subStatus === 'da_huy') {
                    if ($isPaidSuccess) {
                        $logsBatch[] = [
                            'sub_order_id' => $nextSubOrderId,
                            'old_status' => 'cho_thanh_toan',
                            'new_status' => 'cho_xu_ly',
                            'changed_by' => $buyerId,
                            'changed_at' => $tPay->format('Y-m-d H:i:s'),
                        ];
                        $logsBatch[] = [
                            'sub_order_id' => $nextSubOrderId,
                            'old_status' => 'cho_xu_ly',
                            'new_status' => 'da_huy',
                            'changed_by' => $buyerId,
                            'changed_at' => $tCancel->format('Y-m-d H:i:s'),
                        ];
                        $cancelledAt = $tCancel->format('Y-m-d H:i:s');
                        $refundedAt = $tCancel->format('Y-m-d H:i:s');
                    } else {
                        $logsBatch[] = [
                            'sub_order_id' => $nextSubOrderId,
                            'old_status' => 'cho_thanh_toan',
                            'new_status' => 'da_huy',
                            'changed_by' => null, // hệ thống hủy khi thanh toán thất bại
                            'changed_at' => $tPay->copy()->addMinutes(1)->format('Y-m-d H:i:s'),
                        ];
                        $cancelledAt = $tPay->copy()->addMinutes(1)->format('Y-m-d H:i:s');
                    }
                } elseif (in_array($subStatus, ['cho_xu_ly', 'dang_giao', 'da_nhan'], true)) {
                    $logsBatch[] = [
                        'sub_order_id' => $nextSubOrderId,
                        'old_status' => 'cho_thanh_toan',
                        'new_status' => 'cho_xu_ly',
                        'changed_by' => $buyerId,
                        'changed_at' => $tPay->format('Y-m-d H:i:s'),
                    ];

                    if (in_array($subStatus, ['dang_giao', 'da_nhan'], true)) {
                        $logsBatch[] = [
                            'sub_order_id' => $nextSubOrderId,
                            'old_status' => 'cho_xu_ly',
                            'new_status' => 'dang_giao',
                            'changed_by' => $subEntry['owner_id'],
                            'changed_at' => $tShip->format('Y-m-d H:i:s'),
                        ];
                    }

                    if ($subStatus === 'da_nhan') {
                        $logsBatch[] = [
                            'sub_order_id' => $nextSubOrderId,
                            'old_status' => 'dang_giao',
                            'new_status' => 'da_nhan',
                            'changed_by' => $buyerId,
                            'changed_at' => $tDone->format('Y-m-d H:i:s'),
                        ];
                        $completedAt = $tDone->format('Y-m-d H:i:s');
                    }
                }

                $subOrdersBatch[] = [
                    'id' => $nextSubOrderId,
                    'order_id' => $nextOrderId,
                    'shop_id' => $subEntry['shop_id'],
                    'status' => $subStatus,
                    'completed_at' => $completedAt,
                    'cancelled_at' => $cancelledAt,
                    'refunded_at' => $refundedAt,
                ];

                foreach ($subEntry['items'] as $itemIdx => $item) {
                    $orderItemsBatch[] = [
                        'id' => $nextOrderItemId,
                        'sub_order_id' => $nextSubOrderId,
                        'variant_id' => $item['variant_id'],
                        'shop_id' => $subEntry['shop_id'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                    ];

                    // BR09: chỉ đơn con da_nhan mới có đánh giá; sinh ~80% dòng hàng đã nhận.
                    if ($subStatus === 'da_nhan' && (($nextOrderItemId + $itemIdx) % 5 !== 0)) {
                        $reviewsBatch[] = [
                            'order_item_id' => $nextOrderItemId,
                            'rating' => (($nextOrderItemId % 10) === 0) ? 3 : (($nextOrderItemId % 3 === 0) ? 4 : 5),
                            'comment' => $reviewComments[$nextOrderItemId % count($reviewComments)],
                            'created_at' => $tDone->copy()->addHours(mt_rand(1, 72))->format('Y-m-d H:i:s'),
                        ];
                    }

                    $nextOrderItemId++;
                }

                $nextSubOrderId++;
            }

            $nextOrderId++;

            // Xả theo lô 1.000 dòng để giữ bộ nhớ thấp và đảm bảo thứ tự khóa ngoại.
            if (count($ordersBatch) >= 500) {
                $this->flushBatches(
                    $ordersBatch,
                    $paymentsBatch,
                    $subOrdersBatch,
                    $orderItemsBatch,
                    $reviewsBatch,
                    $logsBatch
                );
            }
        }

        $this->flushBatches(
            $ordersBatch,
            $paymentsBatch,
            $subOrdersBatch,
            $orderItemsBatch,
            $reviewsBatch,
            $logsBatch
        );

        foreach ($couponUsedCounts as $cpId => $usedCount) {
            DB::table('coupons')
                ->where('id', $cpId)
                ->update(['used_count' => $usedCount]);
        }
    }

    /**
     * Ghi các lô dữ liệu xuống MySQL theo đúng thứ tự phụ thuộc khóa ngoại.
     */
    private function flushBatches(
        array &$ordersBatch,
        array &$paymentsBatch,
        array &$subOrdersBatch,
        array &$orderItemsBatch,
        array &$reviewsBatch,
        array &$logsBatch
    ): void {
        if ($ordersBatch !== []) {
            DB::table('orders')->insert($ordersBatch);
            $ordersBatch = [];
        }
        if ($paymentsBatch !== []) {
            DB::table('payments')->insert($paymentsBatch);
            $paymentsBatch = [];
        }
        if ($subOrdersBatch !== []) {
            foreach (array_chunk($subOrdersBatch, 1000) as $chunk) {
                DB::table('sub_orders')->insert($chunk);
            }
            $subOrdersBatch = [];
        }
        if ($orderItemsBatch !== []) {
            foreach (array_chunk($orderItemsBatch, 1000) as $chunk) {
                DB::table('order_items')->insert($chunk);
            }
            $orderItemsBatch = [];
        }
        if ($reviewsBatch !== []) {
            foreach (array_chunk($reviewsBatch, 1000) as $chunk) {
                DB::table('reviews')->insert($chunk);
            }
            $reviewsBatch = [];
        }
        if ($logsBatch !== []) {
            foreach (array_chunk($logsBatch, 1000) as $chunk) {
                DB::table('sub_order_status_logs')->insert($chunk);
            }
            $logsBatch = [];
        }
    }
}
