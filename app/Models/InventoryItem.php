<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryItem extends Model
{
    use SoftDeletes;

    public const CATEGORY_CONTACT_LENS = 'contact_lens';
    public const CATEGORY_EYE_DROPS = 'eye_drops';
    public const CATEGORY_SOLUTION = 'solution';
    public const CATEGORY_ACCESSORY = 'accessory';
    public const CATEGORY_GOGGLES = 'goggles';
    public const CATEGORY_OTHER = 'other';

    public const CATEGORIES = [
        self::CATEGORY_CONTACT_LENS => 'Contact Lenses',
        self::CATEGORY_EYE_DROPS => 'Eye Drops & Supplements',
        self::CATEGORY_SOLUTION => 'Solutions & Lens Care',
        self::CATEGORY_ACCESSORY => 'Accessories & Parts',
        self::CATEGORY_GOGGLES => 'Goggles & Protective',
        self::CATEGORY_OTHER => 'Other Optical Retail',
    ];

    protected $fillable = [
        'sku',
        'barcode',
        'name',
        'brand',
        'category',
        'unit',
        'retail_price',
        'cost_price',
        'stock_quantity',
        'reserved_quantity',
        'reorder_threshold',
        'tracks_batches',
        'supplier_id',
        'supplier_name',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'retail_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'reserved_quantity' => 'integer',
            'reorder_threshold' => 'integer',
            'tracks_batches' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class)->orderByRaw('expiration_date IS NULL, expiration_date ASC');
    }

    public function activeBatches(): HasMany
    {
        return $this->batches()->where('quantity_remaining', '>', 0);
    }

    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'stockable')->latest('occurred_at');
    }

    public function availableStock(): int
    {
        return max(0, $this->stock_quantity - $this->reserved_quantity);
    }

    public function isLowStock(): bool
    {
        return $this->availableStock() <= $this->reorder_threshold;
    }
}
