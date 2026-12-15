<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tạo bảng shops (Q01: 1 gian hàng/chủ, BR02) và categories (cây tối đa 4 cấp, chống trùng tên cùng cấp).
     */
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id')->unique('uq_shops_owner');
            $table->string('name', 255);
            $table->text('description');
            $table->string('address', 500);
            $table->string('phone', 11);
            $table->enum('status', ['cho_duyet', 'da_duyet', 'tu_choi'])->default('cho_duyet');
            $table->boolean('is_suspended')->default(false);
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('owner_id', 'fk_shops_owner')
                ->references('id')
                ->on('users')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        DB::statement("
            ALTER TABLE shops
            ADD CONSTRAINT chk_shops_phone
            CHECK (phone REGEXP '^[0-9]{10,11}$')
        ");

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 255);
            // Cột sinh chuẩn hóa NULL -> 0 để UNIQUE chặn trùng tên ngay cả ở danh mục gốc.
            $table->unsignedBigInteger('parent_id_key')->storedAs('IFNULL(parent_id, 0)');

            $table->unique(['parent_id', 'name'], 'uq_categories_parent_name');
            $table->unique(['parent_id_key', 'name'], 'uq_categories_parent_key_name');

            $table->foreign('parent_id', 'fk_categories_parent')
                ->references('id')
                ->on('categories')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
        Schema::dropIfExists('shops');
    }
};
