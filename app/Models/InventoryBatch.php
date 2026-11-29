<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBatch extends Model
{
    protected $fillable = [
        'inventory_item_id',
        'lot_number',
        'expiration_date',
        'quantity_received',
        'quantity_remaining',
        'cost_price',
        'received_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expiration_date' => 'date',
            'quantity_received' => 'integer',
            'quantity_remaining' => 'integer',
            'cost_price' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'batch_id');
    }

    public function isExpired(): bool
    {
        return $this->expiration_date !== null && $this->expiration_date->lt(now()->startOfDay());
    }

    public function isExpiringSoon(int $days = 60): bool
    {
        if ($this->expiration_date === null || $this->isExpired()) {
            return false;
        }

        return $this->expiration_date->lte(now()->addDays($days));
    }
}
