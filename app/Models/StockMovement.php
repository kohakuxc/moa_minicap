<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockMovement extends Model
{
    public $timestamps = false;

    public const TYPE_OPENING = 'opening';
    public const TYPE_RECEIVE = 'receive';
    public const TYPE_SALE = 'sale';
    public const TYPE_RETURN = 'return';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_DAMAGE = 'damage';
    public const TYPE_EXPIRED_WRITEOFF = 'expired_writeoff';
    public const TYPE_COUNT_VARIANCE = 'count_variance';
    public const TYPE_RESERVATION_HOLD = 'reservation_hold';
    public const TYPE_RESERVATION_RELEASE = 'reservation_release';

    public const TYPES = [
        self::TYPE_OPENING => 'Opening Balance',
        self::TYPE_RECEIVE => 'Stock Received (PO)',
        self::TYPE_SALE => 'POS Sale / Dispensed',
        self::TYPE_RETURN => 'Customer Return / Refund',
        self::TYPE_ADJUSTMENT => 'Manual Adjustment',
        self::TYPE_DAMAGE => 'Damaged / Defective',
        self::TYPE_EXPIRED_WRITEOFF => 'Expired Write-Off',
        self::TYPE_COUNT_VARIANCE => 'Cycle Count Variance',
        self::TYPE_RESERVATION_HOLD => 'Reservation Hold',
        self::TYPE_RESERVATION_RELEASE => 'Reservation Released',
    ];

    public const REASON_CODES = [
        'pos_sale' => 'POS Dispensing / Sale',
        'po_receive' => 'Supplier Delivery / PO Receipt',
        'refund_restock' => 'Invoice Refund Restock',
        'damaged' => 'Damaged / Breakage',
        'lost' => 'Lost / Missing',
        'expired' => 'Expired Product Disposal',
        'cycle_count' => 'Physical Stocktake Variance',
        'vendor_return' => 'Returned to Supplier',
        'promo' => 'Clinic Promo / Complimentary',
        'opening_balance' => 'Opening Stock Entry',
    ];

    protected $fillable = [
        'stockable_type',
        'stockable_id',
        'batch_id',
        'movement_type',
        'quantity_delta',
        'balance_after',
        'reason_code',
        'notes',
        'reference_type',
        'reference_id',
        'performed_by',
        'approved_by',
        'occurred_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity_delta' => 'integer',
            'balance_after' => 'integer',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function stockable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'batch_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
