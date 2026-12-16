<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sub_order_id', 'old_status', 'new_status', 'changed_by', 'changed_at'])]
class SubOrderStatusLog extends Model
{
    public $timestamps = false;
    protected function casts(): array { return ['changed_at' => 'datetime']; }
    public function subOrder(): BelongsTo { return $this->belongsTo(SubOrder::class); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'changed_by'); }
}
