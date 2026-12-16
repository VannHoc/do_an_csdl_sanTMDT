<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mỗi dòng của view biểu diễn một biến thể đang được phép niêm yết. */
class SellableProduct extends Model
{
    protected $table = 'v_sellable_products';

    protected $primaryKey = 'variant_id';

    public $timestamps = false;
}
