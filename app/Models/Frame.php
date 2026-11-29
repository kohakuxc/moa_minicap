<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Frame extends Model
{
    use SoftDeletes;

    /**
     * Standard clinic paper-ledger price tiers & special categories (descending display order).
     *
     * @var list<string>
     */
    public const STANDARD_PRICE_TIERS = [
        'P7,000.00',
        'P6,500.00',
        'P6,000.00',
        'P5,600.00',
        'P5,200.00',
        'P5,000.00',
        'P4,500.00',
        'P4,000.00',
        'P3,500.00',
        'P3,000.00',
        'P2,500.00',
        'P2,000.00',
        'P1,500.00',
        'P1,000.00',
        'P700.00',
        'P500.00',
        'RB Sunglasses',
        'Sports Goggles',
        'Kids Frames',
    ];

    private const NUMERIC_TIERS = [
        7000, 6500, 6000, 5600, 5200, 5000, 4500, 4000,
        3500, 3000, 2500, 2000, 1500, 1000, 700, 500,
    ];

    protected $fillable = [
        'sku',
        'barcode',
        'brand',
        'model_name',
        'category',
        'shape',
        'material',
        'color',
        'gender',
        'eye_size',
        'bridge_size',
        'temple_length',
        'retail_price',
        'price_tier_label',
        'cost_price',
        'stock_quantity',
        'reserved_quantity',
        'reorder_threshold',
        'supplier_id',
        'supplier_name',
        'is_consignment',
        'image_url',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'eye_size' => 'integer',
            'bridge_size' => 'integer',
            'temple_length' => 'integer',
            'retail_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'reserved_quantity' => 'integer',
            'reorder_threshold' => 'integer',
            'is_consignment' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class);
    }

    public function tryOnReservations(): HasMany
    {
        return $this->hasMany(TryOnReservation::class);
    }

    public function stockMovements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'stockable')->latest('occurred_at');
    }

    public function availableStock(): int
    {
        return max(0, (int) $this->stock_quantity - (int) ($this->reserved_quantity ?? 0));
    }

    public function isLowStock(): bool
    {
        return $this->availableStock() <= $this->reorder_threshold;
    }

    /**
     * Resolve the frame's bucket label for the Monthly Daily Sheet view.
     */
    public function resolvedPriceTierLabel(): string
    {
        if (is_string($this->price_tier_label) && trim($this->price_tier_label) !== '') {
            return trim($this->price_tier_label);
        }

        if ($this->category === 'kids' || $this->gender === 'kids') {
            return 'Kids Frames';
        }

        if ($this->category === 'sunglasses') {
            return 'RB Sunglasses';
        }

        $price = (float) $this->retail_price;
        foreach (self::NUMERIC_TIERS as $tier) {
            if (abs($price - $tier) < 0.01) {
                return 'P' . number_format($tier, 2);
            }
        }

        // Nearest tier ceiling/floor match if price doesn't match an exact standard row
        foreach (self::NUMERIC_TIERS as $tier) {
            if ($price >= $tier) {
                return 'P' . number_format($tier, 2);
            }
        }

        return 'P500.00';
    }
}
