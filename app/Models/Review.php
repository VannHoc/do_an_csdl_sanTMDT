<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_item_id', 'rating', 'comment'])]
class Review extends Model
{
    public const UPDATED_AT = null;
    public $incrementing = false;
    protected $primaryKey = 'order_item_id';
    protected function casts(): array { return ['rating' => 'integer', 'created_at' => 'datetime']; }
    public function orderItem(): BelongsTo { return $this->belongsTo(OrderItem::class, 'order_item_id'); }
}
