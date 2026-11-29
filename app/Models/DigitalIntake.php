<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DigitalIntake extends Model
{
    public const GLASSES_WEAR_DURATIONS = [
        'not_wearing' => "I don't wear glasses yet / First time",
        'less_than_6_months' => 'Less than 6 months',
        '6_to_12_months' => '6 months – 1 year',
        '1_to_2_years' => '1 – 2 years',
        '3_to_5_years' => '3 – 5 years',
        'more_than_5_years' => 'More than 5 years',
    ];

    protected $fillable = [
        'appointment_id',
        'patient_id',
        'medical_history',
        'symptoms',
        'ocular_history',
        'current_medications',
        'allergies',
        'glasses_wear_duration',
        'submitted_at',
    ];

    public function glassesWearDurationLabel(): ?string
    {
        if (! $this->glasses_wear_duration) {
            return null;
        }

        return self::GLASSES_WEAR_DURATIONS[$this->glasses_wear_duration] ?? $this->glasses_wear_duration;
    }

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }
}
