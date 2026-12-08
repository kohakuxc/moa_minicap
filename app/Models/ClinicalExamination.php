<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Schema;

class ClinicalExamination extends Model
{
    /**
     * Figure 6 Internal Examination (Direct Ophthalmoscopy) fields for OD/OS.
     *
     * @var array<string, string>
     */
    public const INTERNAL_EXAM_FIELDS = [
        'ror' => 'ROR',
        'cd_ratio' => 'C/D Ratio',
        'isnt_rule' => 'ISNT RULE',
        'av_ratio' => 'A/V Ratio',
        'av_crossing' => 'AV Crossing',
        'venous_pulsation' => 'Venous Pulsation',
        'foveal_reflex' => 'Foveal Reflex',
        'macula' => 'Macula',
        'fundus_background' => 'Fundus Background',
    ];

    /**
     * Figure 6 External Examination (SLE) fields for OD/OS.
     *
     * @var array<string, string>
     */
    public const EXTERNAL_EXAM_FIELDS = [
        'eyelashes' => 'Eyelashes',
        'meibomian_gland' => 'Meibomian Gland (Orifice)',
    ];

    protected $fillable = [
        'patient_id',
        'optometrist_id',
        'appointment_id',
        'chief_complaint',
        'visual_acuity_od',
        'visual_acuity_os',
        'sph_od',
        'cyl_od',
        'axis_od',
        'add_od',
        'sph_os',
        'cyl_os',
        'axis_os',
        'add_os',
        'pd',
        'iop_od',
        'iop_os',
        'slit_lamp_notes',
        'fundus_notes',
        'internal_exam',
        'external_exam',
        'diagnosis',
        'management_plan',
        'digital_signature_token',
        'signed_at',
    ];

    protected function casts(): array
    {
        return [
            'sph_od' => 'decimal:2',
            'cyl_od' => 'decimal:2',
            'axis_od' => 'integer',
            'add_od' => 'decimal:2',
            'sph_os' => 'decimal:2',
            'cyl_os' => 'decimal:2',
            'axis_os' => 'integer',
            'add_os' => 'decimal:2',
            'pd' => 'decimal:2',
            'iop_od' => 'decimal:2',
            'iop_os' => 'decimal:2',
            'internal_exam' => 'array',
            'external_exam' => 'array',
            'signed_at' => 'datetime',
        ];
    }

    public static function hasStructuredExamColumns(): bool
    {
        if (static::getConnectionResolver() === null) {
            return false;
        }

        try {
            return Schema::hasTable('clinical_examinations')
                && Schema::hasColumn('clinical_examinations', 'internal_exam')
                && Schema::hasColumn('clinical_examinations', 'external_exam');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Build a concise one-line summary for stored OD/OS structured findings.
     *
     * @param  array<string, array<string, ?string>>|null  $data
     * @param  array<string, string>  $labels
     */
    public static function formatExamSummary(?array $data, array $labels): string
    {
        if (empty($data)) {
            return '';
        }

        $parts = [];
        foreach ($labels as $key => $label) {
            $od = trim((string) ($data['od'][$key] ?? ''));
            $os = trim((string) ($data['os'][$key] ?? ''));
            if ($od === '' && $os === '') {
                continue;
            }
            $parts[] = "{$label}: OD " . ($od !== '' ? $od : '—') . ' / OS ' . ($os !== '' ? $os : '—');
        }

        return implode('; ', $parts);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function optometrist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'optometrist_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class, 'examination_id');
    }

    public function consultation(): HasOne
    {
        return $this->hasOne(Consultation::class, 'clinical_examination_id');
    }
}
