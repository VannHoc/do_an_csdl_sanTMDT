<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartController extends Controller
{
    /** Read this account's cart with current product, shop, and price details. */
    public function index(Request $request): JsonResponse
    {
        $user = $this->activeUser($request);
        $items = DB::table('cart_items as ci')
            ->join('product_variants as v', 'v.id', '=', 'ci.variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('shops as s', 's.id', '=', 'v.shop_id')
            ->join('users as owner', 'owner.id', '=', 's.owner_id')
            ->where('ci.user_id', $user->id)
            ->select(['ci.variant_id', 'ci.quantity', 'v.sku', 'v.name as variant_name', 'v.price', 'v.stock', 'p.id as product_id', 'p.name as product_name', 's.id as shop_id', 's.name as shop_name'])
            ->orderBy('s.id')->orderBy('ci.variant_id')->get();

        return response()->json(['items' => $items]);
    }

    /** Add a quantity to cart; serialize competing changes against the variant's stock row. */
    public function store(Request $request): JsonResponse
    {
        $user = $this->activeUser($request);
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'between:1,999'],
        ]);

        $item = DB::transaction(function () use ($user, $data): object {
            $variant = $this->sellableVariant((int) $data['variant_id'], (int) $user->id, lock: true);
            $line = DB::table('cart_items')->where('user_id', $user->id)->where('variant_id', $variant->id)->lockForUpdate()->first();
            $quantity = (int) ($line->quantity ?? 0) + (int) $data['quantity'];
            abort_if($quantity > 999 || $quantity > $variant->stock, 422, 'Số lượng vượt giới hạn hoặc tồn kho hiện có.');

            DB::table('cart_items')->updateOrInsert(
                ['user_id' => $user->id, 'variant_id' => $variant->id],
                ['quantity' => $quantity],
            );

            return (object) ['variant_id' => $variant->id, 'quantity' => $quantity, 'price' => (int) $variant->price];
        });

        return response()->json($item, 201);
    }

    /** Set a cart line's quantity (1..999), or remove it with DELETE. */
    public function update(Request $request, int $variant): JsonResponse
    {
        $user = $this->activeUser($request);
        $data = $request->validate(['quantity' => ['required', 'integer', 'between:1,999']]);

        $item = DB::transaction(function () use ($user, $variant, $data): object {
            $sellable = $this->sellableVariant($variant, (int) $user->id, lock: true);
            $line = DB::table('cart_items')->where('user_id', $user->id)->where('variant_id', $variant)->lockForUpdate()->first();
            abort_unless($line, 404, 'Không tìm thấy dòng hàng trong giỏ.');
            abort_if((int) $data['quantity'] > $sellable->stock, 422, 'Số lượng vượt tồn kho hiện có.');

            DB::table('cart_items')->where('user_id', $user->id)->where('variant_id', $variant)->update(['quantity' => (int) $data['quantity']]);

            return (object) ['variant_id' => $variant, 'quantity' => (int) $data['quantity'], 'price' => (int) $sellable->price];
        });

        return response()->json($item);
    }

    public function destroy(Request $request, int $variant): JsonResponse
    {
        $user = $this->activeUser($request);
        $deleted = DB::table('cart_items')->where('user_id', $user->id)->where('variant_id', $variant)->delete();
        abort_unless($deleted, 404, 'Không tìm thấy dòng hàng trong giỏ.');

        return response()->json(['message' => 'Đã xóa sản phẩm khỏi giỏ.']);
    }

    private function activeUser(Request $request): object
    {
        $user = $request->user();
        abort_unless($user, 401, 'Bạn cần đăng nhập.');
        abort_if($user->locked_at !== null, 403, 'Tài khoản đang bị khóa.');

        return $user;
    }

    private function sellableVariant(int $variantId, int $buyerId, bool $lock = false): object
    {
        $query = DB::table('product_variants as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('shops as s', 's.id', '=', 'v.shop_id')
            ->join('users as owner', 'owner.id', '=', 's.owner_id')
            ->where('v.id', $variantId)
            ->whereNull('v.discontinued_at')
            ->whereNull('p.discontinued_at')
            ->where('s.status', 'da_duyet')
            ->where('s.is_suspended', false)
            ->whereNull('owner.locked_at')
            ->where('s.owner_id', '<>', $buyerId)
            ->select(['v.id', 'v.price', 'v.stock']);

        if ($lock) {
            $query->lockForUpdate();
        }

        $variant = $query->first();
        abort_unless($variant, 422, 'Sản phẩm không còn được bán hoặc không thể tự mua hàng của mình.');
        abort_if((int) $variant->stock < 1, 422, 'Sản phẩm đã hết hàng.');

        return $variant;
    }
}
