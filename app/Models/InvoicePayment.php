<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoicePayment extends Model
{
    public const TYPE_FULL = 'full';
    public const TYPE_DOWN_PAYMENT = 'down_payment';
    public const TYPE_BALANCE_SETTLEMENT = 'balance_settlement';

    protected $fillable = [
        'invoice_id',
        'installment_type',
        'amount',
        'payment_method',
        'cash_tendered',
        'cash_change',
        'gcash_reference_number',
        'gcash_sender_name',
        'gcash_sender_number',
        'gcash_amount',
        'gcash_paid_at',
        'gcash_receipt_path',
        'gcash_receipt_data',
        'gcash_receipt_mime',
        'received_by',
        'paid_at',
    ];

    protected $hidden = [
        'gcash_receipt_data',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'cash_tendered' => 'decimal:2',
            'cash_change' => 'decimal:2',
            'gcash_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function hasGcashReceipt(): bool
    {
        return filled($this->gcash_receipt_data) || filled($this->gcash_receipt_path);
    }

    public function installmentLabel(): string
    {
        return match ($this->installment_type) {
            self::TYPE_DOWN_PAYMENT => '50% Down-Payment',
            self::TYPE_BALANCE_SETTLEMENT => 'Pickup Balance Settlement',
            default => 'Full Payment',
        };
    }
}
