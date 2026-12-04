<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Consultation extends Model
{
    public const PATIENT_TYPE_OLD = 'old';
    public const PATIENT_TYPE_NEW = 'new';

    public const STATUS_INTAKE = 'intake';
    public const STATUS_COMPLETED = 'completed';

    public const CIVIL_STATUSES = [
        'Single',
        'Married',
        'Widowed',
        'Separated',
    ];

    protected $fillable = [
        'record_number',
        'consultation_date',
        'patient_type',
        'patient_id',
        'appointment_id',
        'queue_ticket_id',
        'clinical_examination_id',
        'created_by',
        'updated_by',
        'optometrist_id',
        'patient_name',
        'address',
        'birthday',
        'age',
        'contact_no',
        'occupation',
        'civil_status',
        'facebook',
        'reason_for_visit',
        'chief_complaint',
        'associated_complaint',
        'ocular_history',
        'medication',
        'medical_history',
        'ar_od_sph',
        'ar_od_cyl',
        'ar_od_axis',
        'ar_od_notes',
        'ar_os_sph',
        'ar_os_cyl',
        'ar_os_axis',
        'ar_os_notes',
        'va_uncorrected_ph',
        'va_uncorrected_od',
        'va_uncorrected_os',
        'habitual_od_sph',
        'habitual_od_cyl',
        'habitual_od_axis',
        'habitual_od_add',
        'habitual_od_va',
        'habitual_od_pd',
        'habitual_os_sph',
        'habitual_os_cyl',
        'habitual_os_axis',
        'habitual_os_add',
        'habitual_os_va',
        'habitual_os_pd',
        'manifest_od_sph',
        'manifest_od_cyl',
        'manifest_od_axis',
        'manifest_od_add',
        'manifest_od_va',
        'manifest_od_pd',
        'manifest_os_sph',
        'manifest_os_cyl',
        'manifest_os_axis',
        'manifest_os_add',
        'manifest_os_va',
        'manifest_os_pd',
        'manifest_add',
        'remarks',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'consultation_date' => 'date',
            'birthday' => 'date',
            'age' => 'integer',
            'ar_od_sph' => 'decimal:2',
            'ar_od_cyl' => 'decimal:2',
            'ar_od_axis' => 'integer',
            'ar_os_sph' => 'decimal:2',
            'ar_os_cyl' => 'decimal:2',
            'ar_os_axis' => 'integer',
            'habitual_od_sph' => 'decimal:2',
            'habitual_od_cyl' => 'decimal:2',
            'habitual_od_axis' => 'integer',
            'habitual_od_add' => 'decimal:2',
            'habitual_od_pd' => 'decimal:2',
            'habitual_os_sph' => 'decimal:2',
            'habitual_os_cyl' => 'decimal:2',
            'habitual_os_axis' => 'integer',
            'habitual_os_add' => 'decimal:2',
            'habitual_os_pd' => 'decimal:2',
            'manifest_od_sph' => 'decimal:2',
            'manifest_od_cyl' => 'decimal:2',
            'manifest_od_axis' => 'integer',
            'manifest_od_add' => 'decimal:2',
            'manifest_od_pd' => 'decimal:2',
            'manifest_os_sph' => 'decimal:2',
            'manifest_os_cyl' => 'decimal:2',
            'manifest_os_axis' => 'integer',
            'manifest_os_add' => 'decimal:2',
            'manifest_os_pd' => 'decimal:2',
            'manifest_add' => 'decimal:2',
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

    public function queueTicket(): BelongsTo
    {
        return $this->belongsTo(QueueTicket::class);
    }

    public function clinicalExamination(): BelongsTo
    {
        return $this->belongsTo(ClinicalExamination::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function optometrist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'optometrist_id');
    }

    /**
     * Generate the next sequential consultation record number (e.g. CF-2026-0001).
     */
    public static function generateRecordNumber(?int $year = null): string
    {
        $year = $year ?? (int) now()->year;
        $prefix = sprintf('CF-%d-', $year);

        $latest = static::where('record_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('record_number');

        $nextSeq = 1;
        if ($latest && preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', $latest, $m)) {
            $nextSeq = ((int) $m[1]) + 1;
        } else {
            $nextSeq = static::whereYear('consultation_date', $year)->count() + 1;
        }

        $candidate = sprintf('%s%04d', $prefix, $nextSeq);
        while (static::where('record_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = sprintf('%s%04d', $prefix, $nextSeq);
        }

        return $candidate;
    }

    /**
     * Format an optical eye reading (ar, habitual, manifest) into clinical shorthand like "Pl = -2.25 x 180".
     */
    public function formatEyeRx(string $prefix, string $eye): string
    {
        $sph = $this->{"{$prefix}_{$eye}_sph"};
        $cyl = $this->{"{$prefix}_{$eye}_cyl"};
        $axis = $this->{"{$prefix}_{$eye}_axis"};
        $notes = $prefix === 'ar' ? $this->{"{$prefix}_{$eye}_notes"} : null;

        $parts = [];
        if ($sph !== null) {
            $val = (float) $sph;
            $parts[] = $val == 0.0 ? 'Pl' : sprintf('%+.2f', $val);
        }

        if ($cyl !== null) {
            $cylVal = (float) $cyl;
            if ($cylVal != 0.0 || $sph === null) {
                $cylFormatted = sprintf('%+.2f', $cylVal);
                $axisFormatted = $axis !== null ? " x {$axis}" : '';
                $parts[] = ($parts !== [] ? '= ' : '') . $cylFormatted . $axisFormatted;
            }
        }

        $summary = implode(' ', $parts);
        if ($notes) {
            $summary = $summary !== '' ? "{$summary} ({$notes})" : $notes;
        }

        return $summary !== '' ? $summary : '—';
    }

    /**
     * Derive a binocular PD for EHR & Refraction transfer (sums monocular OD+OS PDs if both <= 45).
     */
    public function effectiveBinocularPd(): ?float
    {
        $od = $this->manifest_od_pd !== null ? (float) $this->manifest_od_pd : null;
        $os = $this->manifest_os_pd !== null ? (float) $this->manifest_os_pd : null;

        if ($od !== null && $os !== null) {
            if ($od <= 45.0 && $os <= 45.0) {
                return round($od + $os, 2);
            }

            return round($od, 2);
        }

        $single = $od ?? $os;
        if ($single === null) {
            return null;
        }

        return $single <= 45.0 ? round($single * 2, 2) : round($single, 2);
    }
}
