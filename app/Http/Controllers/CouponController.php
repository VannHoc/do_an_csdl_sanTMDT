<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->requireAdmin($request);
        return response()->json(Coupon::query()->orderByDesc('id')->paginate(30));
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $this->validateCoupon($request);
        $data['code'] = mb_strtoupper(trim($data['code']));
        if ($data['type'] === 'tien_co_dinh') $data['max_discount'] = null;
        $data['used_count'] = 0;
        $data['is_active'] = true;
        return response()->json(Coupon::query()->create($data), 201);
    }

    public function update(Request $request, int $coupon): JsonResponse
    {
        $this->requireAdmin($request);
        $model = DB::transaction(function () use ($request, $coupon): Coupon {
            $current = Coupon::query()->lockForUpdate()->findOrFail($coupon);
            $data = $this->validateCoupon($request, $current);
            abort_if((int) $data['usage_limit'] < (int) $current->used_count, 422, 'Giới hạn lượt dùng không được thấp hơn số lượt đã tiêu thụ.');
            $data['code'] = mb_strtoupper(trim($data['code']));
            if ($data['type'] === 'tien_co_dinh') $data['max_discount'] = null;
            unset($data['used_count'], $data['is_active']);
            $current->update($data);
            return $current->fresh();
        });
        return response()->json($model);
    }

    public function setActive(Request $request, int $coupon): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $model = DB::transaction(function () use ($coupon, $data): Coupon {
            $current = Coupon::query()->lockForUpdate()->findOrFail($coupon);
            $current->update(['is_active' => $data['is_active']]);
            return $current->fresh();
        });
        return response()->json($model);
    }

    private function validateCoupon(Request $request, ?Coupon $current = null): array
    {
        $code = mb_strtoupper(trim((string) $request->input('code')));
        $request->merge(['code' => $code]);
        $unique = Rule::unique('coupons', 'code');
        if ($current) $unique->ignore($current->id);
        $valueRules = ['required', 'integer', 'min:1', 'max:9000000000000000'];
        if ($request->input('type') === 'phan_tram') $valueRules[] = 'max:100';

        return $request->validate([
            'code' => ['required', 'string', 'max:50', $unique],
            'type' => ['required', Rule::in(['tien_co_dinh', 'phan_tram'])],
            'value' => $valueRules,
            'max_discount' => [Rule::requiredIf($request->input('type') === 'phan_tram'), 'nullable', 'integer', 'min:1', 'max:9000000000000000'],
            'min_order_amount' => ['required', 'integer', 'min:0', 'max:9000000000000000'],
            'usage_limit' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'expires_at' => ['required', 'date_format:Y-m-d H:i:s', 'after:now'],
        ]);
    }

    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403, 'Chỉ quản trị viên được phép thực hiện thao tác này.');
    }
}
