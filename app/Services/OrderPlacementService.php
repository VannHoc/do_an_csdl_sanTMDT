<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrderPlacementService
{
    /**
     * The stored procedure owns its transaction. Do not wrap this call in DB::transaction().
     * @return int New order id
     */
    public function place(int $buyerId, ?string $couponCode, string $receiverName, string $receiverPhone, string $receiverAddress, array $expectedPrices): int
    {
        try {
            DB::statement('SET @dt05_order_id = NULL');
            DB::statement(
                'CALL sp_place_order_from_cart(?, ?, ?, ?, ?, ?, @dt05_order_id)',
                [$buyerId, $couponCode, $receiverName, $receiverPhone, $receiverAddress, json_encode($expectedPrices, JSON_THROW_ON_ERROR)],
            );

            $result = DB::selectOne('SELECT @dt05_order_id AS order_id');
            $orderId = $result?->order_id;
            if ($orderId === null) {
                throw new RuntimeException('Procedure đặt hàng không trả về mã đơn.');
            }

            return (int) $orderId;
        } finally {
            DB::statement('SET @app_user_id = NULL, @dt05_order_id = NULL');
        }
    }
}
