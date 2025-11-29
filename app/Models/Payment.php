<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'pidx',
        'transaction_id',
        'amount',
        'fee',
        'status',
        'purchase_order_id',
        'purchase_order_name',
        'customer_info',
        'khalti_response',
        'refund_pidx',
        'refund_remarks',
        'refunded_at',
    ];

    protected $casts = [
        'customer_info' => 'array',
        'khalti_response' => 'array',
        'refunded_at' => 'datetime',
        'amount' => 'decimal:2',
        'fee' => 'decimal:2',
    ];

    // Scope for completed payments
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    // Scope for refunded payments
    public function scopeRefunded($query)
    {
        return $query->where('status', 'refunded');
    }

    // Check if payment is completed
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    // Check if payment is refunded
    public function isRefunded(): bool
    {
        return $this->status === 'refunded';
    }

    // Check if payment can be refunded
    public function canBeRefunded(): bool
    {
        return $this->isCompleted() && !$this->isRefunded();
    }
}
