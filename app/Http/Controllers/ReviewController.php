<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    /** A buyer may create one immutable review only after receipt (BR09, Q10). */
    public function store(Request $request, int $orderItem): JsonResponse
    {
        $buyer = $request->user();
        abort_unless($buyer, 401, 'Bạn cần đăng nhập.');
        abort_if($buyer->locked_at !== null, 403, 'Tài khoản đang bị khóa.');
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $review = DB::transaction(function () use ($buyer, $orderItem, $data): Review {
            $line = OrderItem::query()
                ->with('subOrder.order')
                ->lockForUpdate()
                ->findOrFail($orderItem);
            abort_unless((int) $line->subOrder->order->buyer_id === (int) $buyer->id, 404, 'Không tìm thấy dòng hàng.');
            abort_unless($line->subOrder->status === 'da_nhan', 422, 'Chỉ dòng hàng đã nhận mới được đánh giá.');
            abort_if(Review::query()->whereKey($orderItem)->exists(), 409, 'Dòng hàng đã có đánh giá.');

            return Review::query()->create([
                'order_item_id' => $orderItem,
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
            ]);
        });

        return response()->json($review, 201);
    }
}
