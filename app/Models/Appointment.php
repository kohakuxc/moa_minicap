<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;

class Appointment extends Model
{
    protected $fillable = [
        'user_id',
        'doctor_id',
        'service_id',
        'service',
        'specialist',
        'exam_room',
        'starts_at',
        'duration_minutes',
        'notes',
        'reason',
        'status',
        'checked_in_at',
        'check_in_token',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'duration_minutes' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function clinicService(): BelongsTo
    {
        return $this->belongsTo(ClinicService::class, 'service_id');
    }

    public function appointmentNotes(): HasMany
    {
        return $this->hasMany(AppointmentNote::class);
    }

    public function digitalIntake(): HasOne
    {
        return $this->hasOne(DigitalIntake::class);
    }

    public function clinicalExamination(): HasOne
    {
        return $this->hasOne(ClinicalExamination::class);
    }

    public function queueTicket(): HasOne
    {
        return $this->hasOne(QueueTicket::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Automatically mark accepted, un-checked-in appointments as no-show once
     * the current time reaches at least 1 hour past their scheduled start time.
     */
    public static function markExpiredAsNoShow(?CarbonInterface $now = null): int
    {
        $reference = $now ? $now->copy() : now();
        $cutoff = $reference->copy()->subHour();

        $overdue = static::whereIn('status', ['confirmed', 'rescheduled'])
            ->whereNotNull('starts_at')
            ->whereNull('checked_in_at')
            ->where('starts_at', '<=', $cutoff)
            ->get();

        if ($overdue->isEmpty()) {
            return 0;
        }

        $autoReason = 'Automatically marked as no-show (1 hour past scheduled appointment time without check-in).';

        foreach ($overdue as $appointment) {
            $appointment->update([
                'status' => 'no_show',
                'reason' => filled($appointment->reason) ? $appointment->reason : $autoReason,
            ]);

            AuditLog::record(null, 'appointment.auto_marked_no_show', $appointment);
        }

        Cache::forget('admin.dashboard.kpis.' . $reference->toDateString());

        return $overdue->count();
    }
}
