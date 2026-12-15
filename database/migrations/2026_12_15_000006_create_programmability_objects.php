<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Cài đặt các đối tượng lập trình CSDL GĐ4 (3 View, 2 Function, 3 Trigger, 3 Procedure)
     * bằng DB::unprepared() và không dùng DELIMITER theo quy định triển khai Laravel.
     */
    public function up(): void
    {
        $files = [
            database_path('programmability/views.sql'),
            database_path('programmability/functions.sql'),
            database_path('programmability/triggers.sql'),
            database_path('programmability/procedures.sql'),
        ];

        foreach ($files as $filePath) {
            $sql = file_get_contents($filePath);
            if ($sql === false) {
                throw new RuntimeException("Không thể đọc file SQL: {$filePath}");
            }

            foreach ($this->splitSqlStatements($sql) as $statement) {
                DB::unprepared($statement);
            }
        }
    }

    /**
     * Gỡ bỏ các đối tượng lập trình GĐ4 theo thứ tự ngược.
     */
    public function down(): void
    {
        $drops = [
            'DROP PROCEDURE IF EXISTS sp_reconcile_shop_revenue',
            'DROP PROCEDURE IF EXISTS sp_cancel_sub_order',
            'DROP PROCEDURE IF EXISTS sp_place_order_from_cart',
            'DROP TRIGGER IF EXISTS trg_sub_orders_au_audit',
            'DROP TRIGGER IF EXISTS trg_reviews_bi_br09',
            'DROP TRIGGER IF EXISTS trg_cart_items_bi_br11',
            'DROP FUNCTION IF EXISTS fn_order_aggregate_status',
            'DROP FUNCTION IF EXISTS fn_calc_coupon_discount',
            'DROP VIEW IF EXISTS v_shop_revenue_summary',
            'DROP VIEW IF EXISTS v_sellable_products',
            'DROP VIEW IF EXISTS v_public_users_safe',
        ];

        foreach ($drops as $stmt) {
            DB::unprepared($stmt);
        }
    }

    /**
     * Tách file SQL có DELIMITER $$ thành danh sách câu lệnh thuần gửi qua DB::unprepared().
     *
     * @return string[]
     */
    private function splitSqlStatements(string $sql): array
    {
        $lines = preg_split("/\r\n|\n|\r/", $sql) ?: [];
        $delimiter = ';';
        $buffer = '';
        $statements = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Bỏ qua dòng chú thích thuần ở cấp ngoài để tránh tạo chunk rỗng.
            if (trim($buffer) === '' && ($trimmed === '' || str_starts_with($trimmed, '--'))) {
                continue;
            }

            if (preg_match('/^DELIMITER\s+(\S+)\s*$/i', $trimmed, $matches) === 1) {
                if (trim($buffer) !== '') {
                    $statements[] = trim($buffer);
                    $buffer = '';
                }
                $delimiter = $matches[1];
                continue;
            }

            $buffer .= $line . "\n";

            if ($delimiter !== ';' && str_ends_with(rtrim($buffer), $delimiter)) {
                $stmt = substr(rtrim($buffer), 0, -strlen($delimiter));
                if (trim($stmt) !== '') {
                    $statements[] = trim($stmt);
                }
                $buffer = '';
            } elseif ($delimiter === ';' && str_ends_with(rtrim($buffer), ';')) {
                $stmt = substr(rtrim($buffer), 0, -1);
                if (trim($stmt) !== '') {
                    $statements[] = trim($stmt);
                }
                $buffer = '';
            }
        }

        if (trim($buffer) !== '') {
            $statements[] = trim($buffer);
        }

        return $statements;
    }
};
