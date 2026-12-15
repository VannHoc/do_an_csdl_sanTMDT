<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Khởi tạo toàn bộ dữ liệu mẫu tiếng Việt cho đồ án DT05.
     * Bảo đảm chạy lại được (idempotent): dọn sạch bảng nghiệp vụ theo thứ tự ngược FK trước khi nạp lại.
     */
    public function run(): void
    {
        DB::connection()->disableQueryLog();

        $this->resetBusinessTablesIfSeeded();

        $this->call([
            UserAndShopSeeder::class,
            CatalogSeeder::class,
            OrderTransactionSeeder::class,
        ]);
    }

    /**
     * Xóa dữ liệu cũ theo thứ tự ngược khóa ngoại và đặt lại AUTO_INCREMENT
     * để php artisan db:seed chạy lại nhiều lần không lỗi trùng khóa.
     */
    private function resetBusinessTablesIfSeeded(): void
    {
        if (! DB::table('users')->exists()) {
            return;
        }

        $tablesInReverseOrder = [
            'sub_order_status_logs',
            'reviews',
            'order_items',
            'sub_orders',
            'payments',
            'orders',
            'cart_items',
            'coupons',
            'variant_attribute_values',
            'product_variants',
            'product_attributes',
            'products',
        ];

        foreach ($tablesInReverseOrder as $table) {
            DB::table($table)->delete();
        }

        // Bảng categories tự tham chiếu nên xóa dần từ nút lá lên gốc để không vi phạm ON DELETE RESTRICT.
        do {
            $deletedCategories = DB::affectingStatement('
                DELETE c FROM categories c
                LEFT JOIN (
                    SELECT DISTINCT parent_id FROM categories WHERE parent_id IS NOT NULL
                ) p ON p.parent_id = c.id
                WHERE p.parent_id IS NULL
            ');
        } while ($deletedCategories > 0);

        DB::table('shops')->delete();
        DB::table('users')->delete();

        $allTables = array_merge($tablesInReverseOrder, ['categories', 'shops', 'users']);

        // Bảng cần reset AUTO_INCREMENT (bỏ qua 3 bảng PK không tự tăng).
        $autoIncrementTables = array_diff($allTables, [
            'cart_items',
            'variant_attribute_values',
            'reviews',
        ]);

        foreach ($autoIncrementTables as $table) {
            DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
        }
    }
}
