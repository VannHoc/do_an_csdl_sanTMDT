<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['sub_order_id', 'variant_id', 'shop_id', 'quantity', 'unit_price'])]
class OrderItem extends Model
{
    public $timestamps = false;
    protected function casts(): array { return ['quantity' => 'integer', 'unit_price' => 'integer']; }
    public function subOrder(): BelongsTo { return $this->belongsTo(SubOrder::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function review(): HasOne { return $this->hasOne(Review::class, 'order_item_id'); }
}
