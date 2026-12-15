<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tạo bảng reviews (BR09: tối đa 1 đánh giá/dòng hàng) và
     * sub_order_status_logs (nhật ký chuyển trạng thái đơn con).
     */
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->unsignedBigInteger('order_item_id')->primary();
            $table->tinyInteger('rating');
            $table->string('comment', 500)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('order_item_id', 'fk_reviews_order_item')
                ->references('id')
                ->on('order_items')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        DB::statement("
            ALTER TABLE reviews
            ADD CONSTRAINT chk_reviews_rating
            CHECK (rating BETWEEN 1 AND 5)
        ");

        Schema::create('sub_order_status_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sub_order_id');
            $table->enum('old_status', [
                'cho_thanh_toan',
                'cho_xu_ly',
                'dang_giao',
                'da_nhan',
                'da_huy',
            ])->nullable();
            $table->enum('new_status', [
                'cho_thanh_toan',
                'cho_xu_ly',
                'dang_giao',
                'da_nhan',
                'da_huy',
            ]);
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->dateTime('changed_at')->useCurrent();

            $table->index(['sub_order_id', 'changed_at'], 'idx_status_logs_sub_order_time');

            $table->foreign('sub_order_id', 'fk_status_logs_sub_order')
                ->references('id')
                ->on('sub_orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $table->foreign('changed_by', 'fk_status_logs_changed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete()
                ->restrictOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sub_order_status_logs');
        Schema::dropIfExists('reviews');
    }
};
