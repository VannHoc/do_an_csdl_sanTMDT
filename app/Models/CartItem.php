<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Composite key: (user_id, variant_id); Eloquent writes must constrain both columns. */
#[Fillable(['user_id', 'variant_id', 'quantity'])]
class CartItem extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'user_id';

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }

    protected function setKeysForSaveQuery($query)
    {
        return $query
            ->where('user_id', $this->getOriginal('user_id') ?? $this->getAttribute('user_id'))
            ->where('variant_id', $this->getOriginal('variant_id') ?? $this->getAttribute('variant_id'));
    }
}
