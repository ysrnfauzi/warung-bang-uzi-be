<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'menu_item_id', 'menu_name', 'unit_price', 'quantity', 'line_total', 'notes',
    ];

    protected $hidden = ['created_at', 'updated_at'];

    protected $casts = [
        'order_id' => 'integer',
        'menu_item_id' => 'integer',
        'unit_price' => 'decimal:2',
        'quantity' => 'integer',
        'line_total' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
