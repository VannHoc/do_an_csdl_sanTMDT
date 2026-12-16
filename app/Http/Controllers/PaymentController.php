<?php

namespace App\Http\Controllers;

use App\Services\PaymentSimulationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    /** Simulate one whole-order payment result (UC05). */
    public function store(Request $request, int $order, PaymentSimulationService $payments): JsonResponse
    {
        $buyer = $request->user();
        abort_unless($buyer, 401, 'Bạn cần đăng nhập.');
        abort_if($buyer->locked_at !== null, 403, 'Tài khoản đang bị khóa.');
        $data = $request->validate(['result' => ['required', 'in:thanh_cong,that_bai']]);

        return response()->json($payments->process($order, (int) $buyer->id, $data['result']));
    }
}
