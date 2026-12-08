<?php

namespace App\Models;

use App\Notifications\VerifyEmailWithCode;
use App\Support\IdentityNormalizer;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_OPTOMETRIST = 'optometrist';
    public const ROLE_DOCTOR = 'doctor';
    public const ROLE_RECEPTIONIST = 'receptionist';
    public const ROLE_PATIENT = 'patient';

    public const ORIGINAL_ADMIN_EMAIL = 'doctor.demo@moa.local';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'canonical_email',
        'phone',
        'address',
        'date_of_birth',
        'role',
        'password',
        'email_verified_at',
        'phone_verified_at',
        'profile_completed_at',
        'archived_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if (is_string($user->name)) {
                $user->name = IdentityNormalizer::normalizeName($user->name);
            }

            if (is_string($user->email) && $user->email !== '') {
                $user->email = IdentityNormalizer::normalizeEmail($user->email);
                $user->canonical_email = IdentityNormalizer::canonicalEmail($user->email);
            }

            if ($user->phone !== null) {
                $user->phone = IdentityNormalizer::normalizePhone($user->phone);
            }
        });
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function doctorAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'doctor_id');
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(DoctorAvailability::class, 'doctor_id');
    }

    public function leaveBlocks(): HasMany
    {
        return $this->hasMany(DoctorLeaveBlock::class, 'doctor_id');
    }

    public function weeklySchedules(): HasMany
    {
        return $this->hasMany(DoctorWeeklySchedule::class, 'doctor_id');
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function doctorPrescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class, 'doctor_id');
    }

    public function clinicalExaminations(): HasMany
    {
        return $this->hasMany(ClinicalExamination::class, 'patient_id');
    }

    public function consultations(): HasMany
    {
        return $this->hasMany(Consultation::class, 'patient_id');
    }

    public function performedExaminations(): HasMany
    {
        return $this->hasMany(ClinicalExamination::class, 'optometrist_id');
    }

    public function digitalIntakes(): HasMany
    {
        return $this->hasMany(DigitalIntake::class, 'patient_id');
    }

    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class, 'patient_id');
    }

    public function assignedLabOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class, 'optician_id');
    }

    public function queueTickets(): HasMany
    {
        return $this->hasMany(QueueTicket::class, 'patient_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'patient_id');
    }

    public function createdInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'created_by');
    }

    public function recallAlerts(): HasMany
    {
        return $this->hasMany(RecallAlert::class, 'patient_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }

    public function emailOtpCacheKey(): string
    {
        return "email_otp:user:{$this->id}";
    }

    /**
     * Send the email verification notification with both a 6-digit OTP and a signed fallback link.
     */
    public function sendEmailVerificationNotification(): void
    {
        $otp = (string) random_int(100000, 999999);
        $linkExpireMinutes = (int) config('auth.verification.expire', 60);
        $otpExpireMinutes = 15;

        Cache::put($this->emailOtpCacheKey(), [
            'hash' => Hash::make($otp),
            'email' => $this->getEmailForVerification(),
            'attempts' => 0,
        ], now()->addMinutes($otpExpireMinutes));

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes($linkExpireMinutes),
            [
                'id' => $this->getKey(),
                'hash' => sha1($this->getEmailForVerification()),
            ]
        );

        $this->notify(new VerifyEmailWithCode(
            $this->name,
            $verificationUrl,
            $otp,
            $otpExpireMinutes,
            $linkExpireMinutes,
        ));
    }

    public static function hasArchivedAtColumn(): bool
    {
        try {
            return Schema::hasColumn('users', 'archived_at');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function hasActiveSessionColumn(): bool
    {
        try {
            return Schema::hasColumn('users', 'active_session_id');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function hasAddressColumn(): bool
    {
        try {
            return Schema::hasColumn('users', 'address');
        } catch (\Throwable) {
            return false;
        }
    }

    public function scopeActive(Builder $query): Builder
    {
        if (static::hasArchivedAtColumn()) {
            $query->whereNull('archived_at');
        }

        return $query;
    }

    public function scopeArchived(Builder $query): Builder
    {
        if (! static::hasArchivedAtColumn()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereNotNull('archived_at');
    }

    public function isArchived(): bool
    {
        return ! empty($this->archived_at);
    }

    public function isAdmin(): bool
    {
        return ! $this->isArchived() && $this->role === self::ROLE_ADMIN;
    }

    public function isOriginalAdmin(): bool
    {
        return strtolower(trim($this->email)) === self::ORIGINAL_ADMIN_EMAIL;
    }

    public function isOptometrist(): bool
    {
        return ! $this->isArchived() && in_array($this->role, [self::ROLE_OPTOMETRIST, self::ROLE_DOCTOR, self::ROLE_ADMIN], true);
    }

    public function isDoctor(): bool
    {
        return $this->isOptometrist();
    }

    public function isReceptionist(): bool
    {
        return ! $this->isArchived() && in_array($this->role, [self::ROLE_RECEPTIONIST, self::ROLE_ADMIN], true);
    }

    public function isStaff(): bool
    {
        return ! $this->isArchived() && in_array($this->role, [
            self::ROLE_ADMIN,
            self::ROLE_OPTOMETRIST,
            self::ROLE_DOCTOR,
            self::ROLE_RECEPTIONIST,
        ], true);
    }

    public function isPatient(): bool
    {
        return ! $this->isArchived() && $this->role === self::ROLE_PATIENT;
    }

    public function staffHomeRoute(): string
    {
        if ($this->isAdmin()) {
            return '/admin';
        }

        if ($this->isStaff()) {
            return '/admin/appointments?range=today';
        }

        return $this->profile_completed_at ? '/dashboard' : '/profile/create';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'profile_completed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }
}
