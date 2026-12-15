<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tạo nhóm bảng danh mục hàng hóa: products (JSON + FULLTEXT),
     * product_attributes (EAV), product_variants (BR03, BR04) và variant_attribute_values.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_id');
            $table->unsignedBigInteger('category_id');
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->json('specs')->nullable();
            $table->dateTime('discontinued_at')->nullable();
            $table->dateTime('created_at')->useCurrent();

            // Hỗ trợ khóa ngoại kép (product_id, shop_id) từ product_variants.
            $table->unique(['id', 'shop_id'], 'uq_products_id_shop');
            $table->fullText('name', 'ft_products_name');

            $table->foreign('shop_id', 'fk_products_shop')
                ->references('id')
                ->on('shops')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $table->foreign('category_id', 'fk_products_category')
                ->references('id')
                ->on('categories')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        Schema::create('product_attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('name', 50);

            $table->unique(['product_id', 'name'], 'uq_product_attributes_product_name');
            // Hỗ trợ khóa ngoại kép (attribute_id, product_id) từ variant_attribute_values.
            $table->unique(['id', 'product_id'], 'uq_product_attributes_id_product');
            $table->index('name', 'idx_product_attributes_name');

            $table->foreign('product_id', 'fk_product_attributes_product')
                ->references('id')
                ->on('products')
                ->cascadeOnDelete()
                ->restrictOnUpdate();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('shop_id');
            $table->string('sku', 100);
            $table->string('name', 255);
            $table->bigInteger('price');
            $table->integer('stock')->default(0);
            $table->dateTime('discontinued_at')->nullable();

            $table->unique(['shop_id', 'sku'], 'uq_product_variants_shop_sku');
            $table->unique(['id', 'shop_id'], 'uq_product_variants_id_shop');
            $table->unique(['id', 'product_id'], 'uq_product_variants_id_product');

            // Khóa ngoại kép ép biến thể luôn mang đúng shop_id của sản phẩm cha.
            $table->foreign(['product_id', 'shop_id'], 'fk_product_variants_product_shop')
                ->references(['id', 'shop_id'])
                ->on('products')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        DB::statement("
            ALTER TABLE product_variants
            ADD CONSTRAINT chk_product_variants_price_stock
            CHECK (price > 0 AND stock >= 0)
        ");

        Schema::create('variant_attribute_values', function (Blueprint $table) {
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('attribute_id');
            $table->unsignedBigInteger('product_id');
            $table->string('value', 100);

            $table->primary(['variant_id', 'attribute_id']);
            $table->index(['attribute_id', 'value'], 'idx_vav_attribute_value');

            // Hai khóa ngoại kép cùng dùng product_id để ép biến thể và thuộc tính thuộc cùng 1 sản phẩm.
            $table->foreign(['variant_id', 'product_id'], 'fk_vav_variant_product')
                ->references(['id', 'product_id'])
                ->on('product_variants')
                ->cascadeOnDelete()
                ->restrictOnUpdate();

            $table->foreign(['attribute_id', 'product_id'], 'fk_vav_attribute_product')
                ->references(['id', 'product_id'])
                ->on('product_attributes')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('variant_attribute_values');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_attributes');
        Schema::dropIfExists('products');
    }
};
