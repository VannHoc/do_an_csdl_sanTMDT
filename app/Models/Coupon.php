<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'type', 'value', 'max_discount', 'min_order_amount', 'usage_limit', 'used_count', 'expires_at', 'is_active'])]
class Coupon extends Model
{
    public $timestamps = false;
    protected function casts(): array
    {
        return ['value' => 'integer', 'max_discount' => 'integer', 'min_order_amount' => 'integer', 'usage_limit' => 'integer', 'used_count' => 'integer', 'expires_at' => 'datetime', 'is_active' => 'boolean'];
    }
    public function orders(): HasMany { return $this->hasMany(Order::class); }
}
