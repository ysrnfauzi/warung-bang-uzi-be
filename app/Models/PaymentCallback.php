<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Log mentah setiap webhook dari gateway. */
class PaymentCallback extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['payment_id', 'provider', 'provider_ref', 'payload', 'signature_valid', 'processed'];

    protected $casts = [
        'payload' => 'array',
        'signature_valid' => 'boolean',
        'processed' => 'boolean',
    ];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
