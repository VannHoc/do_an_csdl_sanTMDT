<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['order_id', 'shop_id', 'status', 'completed_at', 'cancelled_at', 'refunded_at'])]
class SubOrder extends Model
{
    public $timestamps = false;
    protected function casts(): array { return ['completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'refunded_at' => 'datetime']; }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function shop(): BelongsTo { return $this->belongsTo(Shop::class); }
    public function items(): HasMany { return $this->hasMany(OrderItem::class); }
    public function statusLogs(): HasMany { return $this->hasMany(SubOrderStatusLog::class); }
}
