<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RevenueController extends Controller
{
    /** Completed-order-item gross revenue, based on locked-in price and completion date (Q09). */
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor, 401, 'Bạn cần đăng nhập.');
        abort_if($actor->locked_at !== null, 403, 'Tài khoản đang bị khóa.');
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'shop_id' => ['sometimes', 'integer', 'exists:shops,id'],
        ]);

        $shopId = null;
        if ($actor->role === 'admin') {
            $shopId = isset($data['shop_id']) ? (int) $data['shop_id'] : null;
        } else {
            $shop = $actor->shop;
            abort_unless($shop, 403, 'Tài khoản chưa có gian hàng.');
            if (isset($data['shop_id'])) {
                abort_unless((int) $data['shop_id'] === (int) $shop->id, 403, 'Bạn chỉ được xem doanh thu gian hàng của mình.');
            }
            $shopId = (int) $shop->id;
        }

        $from = Carbon::createFromFormat('Y-m-d', $data['from'], 'Asia/Ho_Chi_Minh')->startOfDay();
        $until = Carbon::createFromFormat('Y-m-d', $data['to'], 'Asia/Ho_Chi_Minh')->addDay()->startOfDay();
        $query = DB::table('sub_orders as so')
            ->join('shops as s', 's.id', '=', 'so.shop_id')
            ->join('order_items as oi', 'oi.sub_order_id', '=', 'so.id')
            ->where('so.status', 'da_nhan')
            ->where('so.completed_at', '>=', $from->format('Y-m-d H:i:s'))
            ->where('so.completed_at', '<', $until->format('Y-m-d H:i:s'))
            ->when($shopId, fn ($builder) => $builder->where('so.shop_id', $shopId));

        $rows = (clone $query)
            ->select('so.shop_id', 's.name as shop_name')
            ->selectRaw('SUM(oi.unit_price * oi.quantity) AS gross_revenue')
            ->groupBy('so.shop_id', 's.name')
            ->orderBy('s.name')
            ->get()
            ->map(static fn ($row) => [
                'shop_id' => (int) $row->shop_id,
                'shop_name' => $row->shop_name,
                'gross_revenue' => (int) $row->gross_revenue,
            ]);

        return response()->json([
            'from' => $data['from'],
            'to' => $data['to'],
            'timezone' => 'Asia/Ho_Chi_Minh',
            'total_gross_revenue' => (int) $rows->sum('gross_revenue'),
            'shops' => $rows,
        ]);
    }
}
