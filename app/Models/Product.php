<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['shop_id', 'category_id', 'name', 'description', 'specs', 'discontinued_at'])]
class Product extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['specs' => 'array', 'discontinued_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function shop(): BelongsTo { return $this->belongsTo(Shop::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function variants(): HasMany { return $this->hasMany(ProductVariant::class); }
    public function attributes(): HasMany { return $this->hasMany(ProductAttribute::class); }
}
