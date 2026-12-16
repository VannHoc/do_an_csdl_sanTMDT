<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['product_id', 'shop_id', 'sku', 'name', 'price', 'stock', 'discontinued_at'])]
class ProductVariant extends Model
{
    public $timestamps = false;
    protected function casts(): array { return ['price' => 'integer', 'stock' => 'integer', 'discontinued_at' => 'datetime']; }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function shop(): BelongsTo { return $this->belongsTo(Shop::class); }
    public function cartItems(): HasMany { return $this->hasMany(CartItem::class, 'variant_id'); }
    public function orderItems(): HasMany { return $this->hasMany(OrderItem::class, 'variant_id'); }
    public function attributeValues(): HasMany { return $this->hasMany(VariantAttributeValue::class, 'variant_id'); }
}
