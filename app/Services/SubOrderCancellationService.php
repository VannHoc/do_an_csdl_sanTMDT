<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SubOrderCancellationService
{
    /** The procedure owns its transaction and enforces ownership, state, stock, and coupon rules. */
    public function cancel(int $subOrderId, int $buyerId): void
    {
        try {
            DB::statement('CALL sp_cancel_sub_order(?, ?)', [$subOrderId, $buyerId]);
        } finally {
            DB::statement('SET @app_user_id = NULL');
        }
    }
}
