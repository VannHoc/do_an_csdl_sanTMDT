<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['buyer_id', 'coupon_id', 'discount_amount', 'receiver_name', 'receiver_phone', 'receiver_address', 'coupon_returned_at'])]
class Order extends Model
{
    public const UPDATED_AT = null;
    protected function casts(): array { return ['discount_amount' => 'integer', 'coupon_returned_at' => 'datetime', 'created_at' => 'datetime']; }
    public function buyer(): BelongsTo { return $this->belongsTo(User::class, 'buyer_id'); }
    public function coupon(): BelongsTo { return $this->belongsTo(Coupon::class); }
    public function payment(): HasOne { return $this->hasOne(Payment::class); }
    public function subOrders(): HasMany { return $this->hasMany(SubOrder::class); }
}
