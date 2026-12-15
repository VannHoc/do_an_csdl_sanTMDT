<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tạo nhóm bảng đơn hàng: orders (đơn tổng), payments (1-1),
     * sub_orders (đơn con tách theo shop - BR06) và order_items (giá chốt - BR07).
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('buyer_id');
            $table->unsignedBigInteger('coupon_id')->nullable();
            $table->bigInteger('discount_amount')->default(0);
            $table->string('receiver_name', 255);
            $table->string('receiver_phone', 11);
            $table->string('receiver_address', 500);
            $table->dateTime('coupon_returned_at')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('buyer_id', 'fk_orders_buyer')
                ->references('id')
                ->on('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $table->foreign('coupon_id', 'fk_orders_coupon')
                ->references('id')
                ->on('coupons')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        DB::statement("
            ALTER TABLE orders
            ADD CONSTRAINT chk_orders_values
            CHECK (
                discount_amount >= 0
                AND receiver_phone REGEXP '^[0-9]{10,11}$'
                AND (coupon_returned_at IS NULL OR coupon_id IS NOT NULL)
            )
        ");

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique('uq_payments_order');
            $table->enum('result', ['thanh_cong', 'that_bai']);
            $table->bigInteger('amount');
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('order_id', 'fk_payments_order')
                ->references('id')
                ->on('orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        DB::statement("
            ALTER TABLE payments
            ADD CONSTRAINT chk_payments_amount
            CHECK (amount >= 0)
        ");

        Schema::create('sub_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('shop_id');
            $table->enum('status', [
                'cho_thanh_toan',
                'cho_xu_ly',
                'dang_giao',
                'da_nhan',
                'da_huy',
            ])->default('cho_thanh_toan');
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('refunded_at')->nullable();

            // BR06: mỗi gian hàng chỉ có đúng 1 đơn con trong 1 lần đặt.
            $table->unique(['order_id', 'shop_id'], 'uq_sub_orders_order_shop');
            // Hỗ trợ khóa ngoại kép (sub_order_id, shop_id) từ order_items.
            $table->unique(['id', 'shop_id'], 'uq_sub_orders_id_shop');

            $table->foreign('order_id', 'fk_sub_orders_order')
                ->references('id')
                ->on('orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $table->foreign('shop_id', 'fk_sub_orders_shop')
                ->references('id')
                ->on('shops')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        DB::statement("
            ALTER TABLE sub_orders
            ADD CONSTRAINT chk_sub_orders_status_timestamps
            CHECK (
                ((status = 'da_nhan' AND completed_at IS NOT NULL) OR (status <> 'da_nhan' AND completed_at IS NULL))
                AND ((status = 'da_huy' AND cancelled_at IS NOT NULL) OR (status <> 'da_huy' AND cancelled_at IS NULL))
                AND (refunded_at IS NULL OR status = 'da_huy')
            )
        ");

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sub_order_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('shop_id');
            $table->integer('quantity');
            $table->bigInteger('unit_price');

            $table->unique(['sub_order_id', 'variant_id'], 'uq_order_items_sub_order_variant');

            // Hai khóa ngoại kép dùng chung shop_id để chặn lệch gian hàng giữa đơn con và biến thể.
            $table->foreign(['sub_order_id', 'shop_id'], 'fk_order_items_sub_order_shop')
                ->references(['id', 'shop_id'])
                ->on('sub_orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $table->foreign(['variant_id', 'shop_id'], 'fk_order_items_variant_shop')
                ->references(['id', 'shop_id'])
                ->on('product_variants')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        DB::statement("
            ALTER TABLE order_items
            ADD CONSTRAINT chk_order_items_qty_price
            CHECK (quantity BETWEEN 1 AND 999 AND unit_price > 0)
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('sub_orders');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('orders');
    }
};
