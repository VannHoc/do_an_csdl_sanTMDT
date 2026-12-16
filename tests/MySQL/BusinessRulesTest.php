<?php

namespace Tests\MySQL;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Stored procedures commit independently. Run only in the disposable GĐ7 database.
class BusinessRulesTest extends TestCase
{
    private int $buyer;

    private object $first;

    private object $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('dt05_test', DB::scalar('SELECT DATABASE()'));
        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
        $this->assertSame('1', getenv('DT05_EPHEMERAL'));
        $this->buyer = DB::table('users')->insertGetId([
            'name' => 'GĐ7', 'email' => uniqid().'@example.test', 'password_hash' => 'unused',
        ]);
        $available = DB::table('v_sellable_products')->where('stock', '>=', 2)->orderBy('variant_id');
        $this->first = $available->first();
        $this->second = $available->where('shop_id', '<>', $this->first->shop_id)->first();
    }

    private function rejected(int $errno, string $reason, callable $action): void
    {
        try {
            $action();
            $this->fail('MySQL accepted an invalid operation: '.$reason);
        } catch (QueryException $e) {
            $this->assertSame($errno, $e->errorInfo[1], $e->getMessage());
            $this->assertStringContainsString($reason, $e->errorInfo[2]);
        }
    }

    public static function violations(): array
    {
        return [
            'duplicate email' => [1062, 'uq_users_email', 'UPDATE users SET email = (SELECT email FROM (SELECT email FROM users ORDER BY id LIMIT 1) u) WHERE id = ?'],
            'unknown user' => [1452, 'fk_cart_items_user', 'INSERT INTO cart_items VALUES (0, ?, 1)'],
            'negative price' => [3819, 'chk_product_variants_price_stock', 'UPDATE product_variants SET price = -1 WHERE id = ?'],
            'negative stock' => [3819, 'chk_product_variants_price_stock', 'UPDATE product_variants SET stock = -1 WHERE id = ?'],
            'lock without reason' => [3819, 'chk_users_lock_reason', 'UPDATE users SET locked_at = NOW() WHERE id = ?'],
        ];
    }

    #[DataProvider('violations')]
    public function test_constraints(int $errno, string $constraint, string $sql): void
    {
        $id = str_contains($sql, 'UPDATE users') ? $this->buyer : $this->first->variant_id;
        $this->rejected($errno, $constraint, fn () => DB::statement($sql, [$id]));
    }

    private function add(object $item, int $quantity = 2, ?int $user = null): void
    {
        DB::table('cart_items')->insert([
            'user_id' => $user ?? $this->buyer, 'variant_id' => $item->variant_id, 'quantity' => $quantity,
        ]);
    }

    private function checkout(?string $coupon = null): int
    {
        DB::statement("CALL sp_place_order_from_cart(?, ?, 'Test', '0900000000', 'Ha Noi', @oid)", [$this->buyer, $coupon]);

        return DB::scalar('SELECT @oid');
    }

    public function test_cart_quantity_limit(): void
    {
        $this->rejected(3819, 'chk_cart_items_quantity', fn () => $this->add($this->first, 1000));
    }

    public function test_seller_cannot_buy_own_variant(): void
    {
        $this->rejected(1644, 'BR11', fn () => $this->add($this->first, 1, $this->first->shop_owner_id));
    }

    public function test_unreceived_item_cannot_be_reviewed(): void
    {
        $id = DB::table('order_items as i')->join('sub_orders as s', 's.id', 'i.sub_order_id')
            ->where('s.status', 'dang_giao')->value('i.id');
        $this->assertNotNull($id);
        $this->rejected(1644, 'BR09', fn () => DB::table('reviews')->insert(['order_item_id' => $id, 'rating' => 5]));
    }

    public function test_insufficient_stock_preserves_cart(): void
    {
        $this->add($this->first);
        $variant = DB::table('product_variants')->where('id', $this->first->variant_id);
        $variant->update(['stock' => 1]);
        try {
            $this->rejected(1644, 'BR05', fn () => $this->checkout());
            $this->assertSame(1, $variant->value('stock'));
            $this->assertDatabaseHas('cart_items', ['user_id' => $this->buyer, 'quantity' => 2]);
            $this->assertDatabaseMissing('orders', ['buyer_id' => $this->buyer]);
        } finally {
            $variant->update(['stock' => $this->first->stock]);
        }
    }

    public function test_expired_coupon_is_rejected(): void
    {
        $this->add($this->first);
        DB::table('coupons')->insert([
            'code' => 'GD7EXPIRED', 'type' => 'tien_co_dinh', 'value' => 1,
            'usage_limit' => 1, 'expires_at' => '2020-01-01 00:00:00',
        ]);
        $this->rejected(1644, 'da het han', fn () => $this->checkout('GD7EXPIRED'));
        $this->assertDatabaseHas('coupons', ['code' => 'GD7EXPIRED', 'used_count' => 0]);
        $this->assertDatabaseMissing('orders', ['buyer_id' => $this->buyer]);
    }

    public function test_split_by_shop_and_restore_stock_only_once(): void
    {
        $this->add($this->first);
        $this->add($this->second);
        $order = $this->checkout();
        $parts = DB::table('sub_orders')->where('order_id', $order)->pluck('id', 'shop_id');
        $this->assertCount(2, $parts);
        $this->assertDatabaseMissing('cart_items', ['user_id' => $this->buyer]);
        foreach ([$this->first, $this->second] as $item) {
            $part = $parts[$item->shop_id];
            $this->assertDatabaseHas('order_items', [
                'sub_order_id' => $part, 'variant_id' => $item->variant_id, 'quantity' => 2, 'unit_price' => $item->price,
            ]);
            $this->assertDatabaseHas('product_variants', ['id' => $item->variant_id, 'stock' => $item->stock - 2]);
            $cancel = fn () => DB::statement('CALL sp_cancel_sub_order(?, ?)', [$part, $this->buyer]);
            $cancel();
            $this->rejected(1644, 'BR08', $cancel);
            $this->assertDatabaseHas('product_variants', ['id' => $item->variant_id, 'stock' => $item->stock]);
            $this->assertDatabaseHas('sub_order_status_logs', [
                'sub_order_id' => $part, 'old_status' => 'cho_thanh_toan', 'new_status' => 'da_huy', 'changed_by' => $this->buyer,
            ]);
        }
    }

    public function test_failure_after_stock_update_rolls_back_whole_order(): void
    {
        $this->add($this->first);
        $this->add($this->second);
        // DELETE is the last step, after both shops' orders and stock changes.
        DB::unprepared("CREATE TRIGGER gd7_fail BEFORE DELETE ON cart_items FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'GD7 rollback'");
        try {
            $this->rejected(1644, 'GD7 rollback', fn () => $this->checkout());
            $this->assertDatabaseMissing('orders', ['buyer_id' => $this->buyer]);
            foreach ([$this->first, $this->second] as $item) {
                $this->assertDatabaseHas('cart_items', ['user_id' => $this->buyer, 'variant_id' => $item->variant_id, 'quantity' => 2]);
                $this->assertDatabaseHas('product_variants', ['id' => $item->variant_id, 'stock' => $item->stock]);
            }
        } finally {
            DB::unprepared('DROP TRIGGER gd7_fail');
        }
    }
}
