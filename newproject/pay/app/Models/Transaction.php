<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'origin',
        'request',
        'response',
        'service',
        'type',
        'status',
        'amount',
        'comment',
        'customer_email',
        'phone_number',
        'reference',
        'initial_reference',
        'callback_url',
        'feda_customer_id',
        'feda_initial_transaction_id',
        'feda_transaction_id',
        'feda_currency_json',
        'feda_payment_mode',
    ];

    public function plateform(): BelongsTo
    {
        return $this->belongsTo(Plateform::class, 'origin', 'origin');
    }
}
