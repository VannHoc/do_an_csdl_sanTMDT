<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShopController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        $shop = Shop::query()->where('owner_id', $user->id)->first();

        return response()->json($shop);
    }

    /** Submit or resubmit a seller application; one shop per account (Q01, Q02). */
    public function apply(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        abort_if($user->locked_at !== null, 403, 'Tài khoản đang bị khóa.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'address' => ['required', 'string', 'max:500'],
            'phone' => ['required', 'string', 'regex:/^[0-9]{10,11}$/'],
        ]);
        foreach (['name', 'description', 'address', 'phone'] as $field) $data[$field] = trim($data[$field]);
        abort_if($data['name'] === '' || $data['description'] === '' || $data['address'] === '', 422, 'Thông tin gian hàng không được để trống.');

        $shop = DB::transaction(function () use ($user, $data): Shop {
            $shop = Shop::query()->where('owner_id', $user->id)->lockForUpdate()->first();
            if ($shop) {
                abort_unless($shop->status === 'tu_choi' || $shop->status === 'cho_duyet', 409, 'Gian hàng đã được duyệt, không thể gửi lại hồ sơ.');
                $shop->fill($data);
                $shop->status = 'cho_duyet';
                $shop->save();
                return $shop;
            }

            return Shop::query()->create($data + ['owner_id' => $user->id, 'status' => 'cho_duyet']);
        });

        return response()->json($shop, 201);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $this->requireAdmin($request);

        return response()->json(Shop::query()->with('owner:id,name,email')->orderBy('status')->orderBy('id')->paginate(30));
    }

    public function review(Request $request, int $shop): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate(['status' => ['required', 'in:da_duyet,tu_choi']]);
        DB::transaction(function () use ($shop, $data): void {
            $model = Shop::query()->lockForUpdate()->findOrFail($shop);
            if ($model->status === $data['status']) return;
            abort_unless($model->status === 'cho_duyet', 409, 'Chỉ hồ sơ đang chờ duyệt mới có thể được xử lý.');
            $model->update(['status' => $data['status']]);
        });

        return response()->json(Shop::query()->findOrFail($shop));
    }

    public function suspend(Request $request, int $shop): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate(['is_suspended' => ['required', 'boolean']]);
        $model = Shop::query()->findOrFail($shop);
        $model->update(['is_suspended' => $data['is_suspended']]);

        return response()->json($model->fresh());
    }

    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403, 'Chỉ quản trị viên được phép thực hiện thao tác này.');
    }
}
