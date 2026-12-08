<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class RecallAlert extends Model
{
    public const TYPE_ANNUAL_EXAM = 'annual_exam';
    public const TYPE_CONTACT_LENS_REFILL = 'contact_lens_refill';
    public const TYPE_FOLLOW_UP = 'follow_up';

    public const STATUS_PENDING = 'pending';
    public const STATUS_NOTIFIED = 'notified';
    public const STATUS_BOOKED = 'booked';
    public const STATUS_DISMISSED = 'dismissed';

    public const SOURCE_CONSULTATION = 'consultation';
    public const SOURCE_GLASSES_DISPENSED = 'glasses_dispensed';
    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'patient_id',
        'consultation_id',
        'lab_order_id',
        'appointment_id',
        'recall_type',
        'source',
        'service_name',
        'interval_months',
        'due_date',
        'status',
        'last_notified_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'last_notified_at' => 'datetime',
            'interval_months' => 'integer',
        ];
    }

    public static function hasExtendedColumns(): bool
    {
        try {
            return Schema::hasColumn('recall_alerts', 'source')
                && Schema::hasColumn('recall_alerts', 'appointment_id');
        } catch (\Throwable) {
            return false;
        }
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class, 'consultation_id');
    }

    public function labOrder(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class, 'lab_order_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_NOTIFIED], true)
            && $this->due_date !== null
            && $this->due_date->isPast()
            && ! $this->due_date->isToday();
    }

    public function isDueSoon(int $days = 14): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_NOTIFIED], true)
            && $this->due_date !== null
            && $this->due_date->lte(now()->startOfDay()->addDays($days));
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_GLASSES_DISPENSED => 'After Glasses Dispensed',
            self::SOURCE_CONSULTATION => 'After Consultation',
            default => 'Manual Recall',
        };
    }

    public function statusLabel(): string
    {
        if ($this->isOverdue()) {
            return 'Overdue';
        }

        return match ($this->status) {
            self::STATUS_BOOKED => 'Scheduled',
            self::STATUS_NOTIFIED => 'Notified',
            self::STATUS_DISMISSED => 'Dismissed',
            default => 'Pending',
        };
    }

    public static function releaseBookedAppointment(int $appointmentId): void
    {
        if (! self::hasExtendedColumns()) {
            return;
        }

        self::where('appointment_id', $appointmentId)
            ->update([
                'appointment_id' => null,
                'status' => self::STATUS_PENDING,
            ]);
    }
}
