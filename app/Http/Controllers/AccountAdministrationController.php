<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountAdministrationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->requireAdmin($request);
        return response()->json(User::query()->select(['id', 'name', 'email', 'role', 'locked_at', 'lock_reason'])->orderBy('id')->paginate(30));
    }

    public function lock(Request $request, int $user): JsonResponse
    {
        $admin = $this->requireAdmin($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:1', 'max:500']]);
        $data['reason'] = trim($data['reason']);
        abort_if($data['reason'] === '', 422, 'Lý do khóa không được để trống.');
        $target = User::query()->findOrFail($user);
        abort_if($target->id === $admin->id || $target->role === 'admin', 403, 'Không được khóa chính mình hoặc tài khoản quản trị.');

        DB::transaction(function () use ($target, $data): void {
            $locked = User::query()->lockForUpdate()->findOrFail($target->id);
            if ($locked->locked_at === null) {
                $locked->update(['locked_at' => now(), 'lock_reason' => trim($data['reason'])]);
            }
        });

        return response()->json($target->fresh()->only(['id', 'name', 'email', 'role', 'locked_at', 'lock_reason']));
    }

    public function unlock(Request $request, int $user): JsonResponse
    {
        $admin = $this->requireAdmin($request);
        $target = User::query()->findOrFail($user);
        abort_if($target->id === $admin->id || $target->role === 'admin', 403, 'Không được mở khóa chính mình hoặc tài khoản quản trị.');

        DB::transaction(function () use ($target): void {
            User::query()->lockForUpdate()->findOrFail($target->id)->update(['locked_at' => null, 'lock_reason' => null]);
        });

        return response()->json($target->fresh()->only(['id', 'name', 'email', 'role', 'locked_at', 'lock_reason']));
    }

    private function requireAdmin(Request $request): User
    {
        $admin = $request->user();
        abort_unless($admin && $admin->role === 'admin', 403, 'Chỉ quản trị viên được phép thực hiện thao tác này.');
        return $admin;
    }
}
