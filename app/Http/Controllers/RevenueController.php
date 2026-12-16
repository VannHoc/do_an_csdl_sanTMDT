<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RevenueController extends Controller
{
    // Đăng nhập phiên tối thiểu cho UC12 khi UC01 chưa có giao diện chung.
    public function login(Request $request)
    {
        $input = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:255']);
        if (! Auth::attempt(['email' => mb_strtolower(trim($input['email'])), 'password' => $input['password'], 'locked_at' => null])) {
            return back()->withErrors(['email' => 'Thông tin đăng nhập không đúng hoặc tài khoản đã bị khóa.']);
        }
        $request->session()->regenerate();

        return to_route('revenue');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('revenue');
    }

    public function index(Request $request)
    {
        $user = $request->user();
        if (! $user || $user->locked_at) {
            if ($user) {
                $this->logout($request);
            }
            abort_if($request->expectsJson(), 401);

            return view('khanh.login');
        }
        $admin = $user->role === 'admin';
        $shops = DB::table('shops')->when(! $admin, fn ($q) => $q->where('owner_id', $user->id))
            ->orderBy('name')->pluck('name', 'id');
        if (! $admin && $shops->isEmpty()) {
            abort_if($request->expectsJson(), 403);

            return response()->view('khanh.denied', [], 403);
        }
        $today = CarbonImmutable::now('Asia/Ho_Chi_Minh');
        $request->mergeIfMissing(['from' => $today->startOfMonth()->toDateString(), 'to' => $today->toDateString()]);
        $data = $request->validate([
            'shop' => 'nullable|integer|min:1|max:9223372036854775807',
            'from' => 'required|date_format:Y-m-d|after_or_equal:1000-01-01',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'page' => 'sometimes|integer|min:1|max:1000000',
        ], ['to.after_or_equal' => 'Ngày kết thúc không được trước ngày bắt đầu.',
            '*.date_format' => 'Ngày không hợp lệ.', '*.required' => 'Vui lòng nhập đủ khoảng ngày.']);
        $shop = isset($data['shop']) ? (int) $data['shop'] : ($admin ? null : $shops->keys()->first());
        abort_if($shop !== null && ! $shops->has($shop), 403);
        $from = $data['from'];
        $to = $data['to'];

        // UC12, BR06–07, Q09: cùng một tập đơn cho tổng và chi tiết, không giới hạn 200 dòng.
        // Kết nối MySQL +07:00, completed_at là DATETIME chính xác tới giây.
        $result = DB::transaction(function () use ($from, $to, $shop, $shops) {
            $lines = DB::table('sub_orders as so')
                ->join('order_items as oi', 'oi.sub_order_id', '=', 'so.id')
                ->whereColumn('oi.shop_id', 'so.shop_id')
                ->where('so.status', 'da_nhan')
                ->whereBetween('so.completed_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->when($shop !== null, fn ($q) => $q->where('so.shop_id', $shop));
            $summary = (clone $lines)->select('so.shop_id')
                ->selectRaw('COUNT(DISTINCT so.id) AS orders, SUM(oi.quantity) AS units, SUM(oi.unit_price * oi.quantity) AS revenue')
                ->groupBy('so.shop_id')->get()->keyBy('shop_id');
            $totals = collect(['orders', 'units', 'revenue'])->mapWithKeys(fn ($field) => [$field => $summary->sum($field)]);
            $details = $lines->select('so.id', 'so.order_id', 'so.shop_id', 'so.completed_at')
                ->selectRaw('SUM(oi.quantity) AS units, SUM(oi.unit_price * oi.quantity) AS revenue')
                ->groupBy('so.id', 'so.order_id', 'so.shop_id', 'so.completed_at')
                ->orderByDesc('so.completed_at')->orderByDesc('so.id')
                ->paginate(20, ['*'], 'page', null, $totals['orders'])->withQueryString();
            foreach ($details as $row) {
                $row->shop_name = $shops[$row->shop_id];
            }

            return compact('totals', 'details', 'summary');
        });

        $result += compact('from', 'to', 'shop', 'shops', 'admin');

        return $request->expectsJson() ? response()->json($result) : view('khanh.revenue', $result);
    }
}
