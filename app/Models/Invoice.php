<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PARTIALLY_PAID = 'partially_paid';
    public const STATUS_PAID = 'paid';
    public const STATUS_REFUNDED = 'refunded';

    public const METHOD_CASH = 'cash';
    public const METHOD_GCASH = 'gcash';

    protected $fillable = [
        'invoice_number',
        'patient_id',
        'appointment_id',
        'lab_order_id',
        'subtotal',
        'discount_amount',
        'patient_payable_amount',
        'total_paid',
        'balance_due',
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
        'payment_status',
        'refund_reason',
        'refund_approved_by',
        'created_by',
        'reconciled_at',
    ];

    protected $hidden = [
        'gcash_receipt_data',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'patient_payable_amount' => 'decimal:2',
            'total_paid' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'cash_tendered' => 'decimal:2',
            'cash_change' => 'decimal:2',
            'gcash_amount' => 'decimal:2',
            'reconciled_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function labOrder(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class);
    }

    public function refundApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refund_approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderBy('paid_at');
    }

    public function remainingBalance(): float
    {
        if ($this->payment_status === self::STATUS_REFUNDED || $this->payment_status === self::STATUS_PAID) {
            return 0.0;
        }

        if ($this->balance_due !== null) {
            return max(0.0, round((float) $this->balance_due, 2));
        }

        return max(0.0, round((float) $this->patient_payable_amount - (float) $this->total_paid, 2));
    }

    public function isPartiallyPaid(): bool
    {
        return $this->payment_status === self::STATUS_PARTIALLY_PAID && $this->remainingBalance() > 0;
    }

    public function hasGcashReceipt(): bool
    {
        return filled($this->gcash_receipt_data) || filled($this->gcash_receipt_path);
    }

    public function paymentMethodLabel(): string
    {
        return match ($this->payment_method) {
            self::METHOD_GCASH => 'GCash',
            self::METHOD_CASH => 'Cash',
            default => ucfirst(str_replace('_', ' ', (string) $this->payment_method)),
        };
    }
}
