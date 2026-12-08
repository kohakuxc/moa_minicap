<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabOrder extends Model
{
    public const STATUS_ORDERED = 'ordered';
    public const STATUS_IN_EDGING_COATING = 'in_edging_coating';
    public const STATUS_DELIVERED_BY_SUPPLIER = 'delivered_by_supplier';
    public const STATUS_QUALITY_CHECK = 'quality_check';
    public const STATUS_READY_FOR_PICKUP = 'ready_for_pickup';
    public const STATUS_DISPENSED = 'dispensed';
    public const STATUS_CANCELLED = 'cancelled';

    public function statusLabel(?string $status = null): string
    {
        return match ($status ?? $this->status) {
            self::STATUS_ORDERED => 'Ordered',
            self::STATUS_IN_EDGING_COATING => 'In Edging & Coating',
            self::STATUS_DELIVERED_BY_SUPPLIER => 'Delivered by Supplier',
            self::STATUS_QUALITY_CHECK => 'Quality Check',
            self::STATUS_READY_FOR_PICKUP => 'Ready for Patient Pickup',
            self::STATUS_DISPENSED => 'Dispensed to Patient',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', (string) ($status ?? $this->status))),
        };
    }

    protected $fillable = [
        'order_number',
        'patient_id',
        'prescription_id',
        'frame_id',
        'lens_catalog_id',
        'optician_id',
        'supplier_id',
        'lab_vendor',
        'supplier_email',
        'supplier_notified_at',
        'status',
        'estimated_completion_date',
        'completed_at',
        'lab_notes',
    ];

    protected function casts(): array
    {
        return [
            'estimated_completion_date' => 'date',
            'completed_at' => 'datetime',
            'supplier_notified_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function frame(): BelongsTo
    {
        return $this->belongsTo(Frame::class);
    }

    public function lensCatalog(): BelongsTo
    {
        return $this->belongsTo(LensCatalog::class);
    }

    public function optician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'optician_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
