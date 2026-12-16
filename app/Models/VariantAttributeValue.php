<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Composite key: (variant_id, attribute_id); Eloquent writes must constrain both columns. */
#[Fillable(['variant_id', 'attribute_id', 'product_id', 'value'])]
class VariantAttributeValue extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'variant_id';

    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function attribute(): BelongsTo { return $this->belongsTo(ProductAttribute::class, 'attribute_id'); }

    protected function setKeysForSaveQuery($query)
    {
        return $query
            ->where('variant_id', $this->getOriginal('variant_id') ?? $this->getAttribute('variant_id'))
            ->where('attribute_id', $this->getOriginal('attribute_id') ?? $this->getAttribute('attribute_id'));
    }
}
