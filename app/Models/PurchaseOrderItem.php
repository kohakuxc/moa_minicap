<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PurchaseOrderItem extends Model
{
    protected $fillable = [
        'purchase_order_id',
        'stockable_type',
        'stockable_id',
        'quantity_ordered',
        'quantity_received',
        'unit_cost',
        'lot_number',
        'expiration_date',
    ];

    protected function casts(): array
    {
        return [
            'quantity_ordered' => 'integer',
            'quantity_received' => 'integer',
            'unit_cost' => 'decimal:2',
            'expiration_date' => 'date',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function stockable(): MorphTo
    {
        return $this->morphTo();
    }

    public function remainingToReceive(): int
    {
        return max(0, $this->quantity_ordered - $this->quantity_received);
    }
}
