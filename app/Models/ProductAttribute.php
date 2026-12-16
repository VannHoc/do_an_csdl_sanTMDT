<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['product_id', 'name'])]
class ProductAttribute extends Model
{
    public $timestamps = false;
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function values(): HasMany { return $this->hasMany(VariantAttributeValue::class, 'attribute_id'); }
}
