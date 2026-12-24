<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jejak perubahan status order. changed_by NULL = diubah sistem (callback/job). */
class OrderStatusLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'from_status', 'to_status', 'changed_by'];

    protected $casts = [
        'order_id' => 'integer',
        'changed_by' => 'integer',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
