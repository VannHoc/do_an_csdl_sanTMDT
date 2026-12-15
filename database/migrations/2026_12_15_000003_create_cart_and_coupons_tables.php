<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tạo bảng giỏ hàng tạm (cart_items) và mã giảm giá toàn sàn (coupons, BR10).
     */
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('variant_id');
            $table->integer('quantity');

            $table->primary(['user_id', 'variant_id']);

            $table->foreign('user_id', 'fk_cart_items_user')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete()
                ->restrictOnUpdate();

            $table->foreign('variant_id', 'fk_cart_items_variant')
                ->references('id')
                ->on('product_variants')
                ->cascadeOnDelete()
                ->restrictOnUpdate();
        });

        DB::statement("
            ALTER TABLE cart_items
            ADD CONSTRAINT chk_cart_items_quantity
            CHECK (quantity BETWEEN 1 AND 999)
        ");

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique('uq_coupons_code');
            $table->enum('type', ['tien_co_dinh', 'phan_tram']);
            $table->bigInteger('value');
            $table->bigInteger('max_discount')->nullable();
            $table->bigInteger('min_order_amount')->default(0);
            $table->integer('usage_limit');
            $table->integer('used_count')->default(0);
            $table->dateTime('expires_at');
            $table->boolean('is_active')->default(true);
        });

        DB::statement("
            ALTER TABLE coupons
            ADD CONSTRAINT chk_coupons_rules
            CHECK (
                used_count >= 0
                AND usage_limit > 0
                AND used_count <= usage_limit
                AND min_order_amount >= 0
                AND (
                    (type = 'tien_co_dinh' AND value > 0)
                    OR (
                        type = 'phan_tram'
                        AND value BETWEEN 1 AND 100
                        AND max_discount IS NOT NULL
                        AND max_discount > 0
                    )
                )
            )
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('cart_items');
    }
};
