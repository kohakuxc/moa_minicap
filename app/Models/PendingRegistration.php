<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PendingRegistration extends Model
{
    protected $fillable = [
        'token',
        'name',
        'email',
        'canonical_email',
        'phone',
        'date_of_birth',
        'password',
        'email_token_hash',
        'email_otp_hash',
        'email_otp_expires_at',
        'email_otp_attempts',
        'email_verified_at',
        'phone_otp_hash',
        'phone_otp_expires_at',
        'phone_otp_attempts',
        'phone_verified_at',
        'last_sms_sent_at',
        'last_email_sent_at',
        'expires_at',
    ];

    protected $hidden = [
        'password',
        'email_token_hash',
        'email_otp_hash',
        'phone_otp_hash',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'email_otp_expires_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'phone_otp_expires_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_sms_sent_at' => 'datetime',
            'last_email_sent_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phone_verified_at !== null;
    }

    public function isFullyVerified(): bool
    {
        if (! $this->hasVerifiedEmail()) {
            return false;
        }

        if (config('services.sms.otp_enabled', false)) {
            return $this->hasVerifiedPhone();
        }

        return true;
    }

    public function isEmailOtpExpired(): bool
    {
        return $this->email_otp_expires_at === null || $this->email_otp_expires_at->isPast();
    }

    public function isPhoneOtpExpired(): bool
    {
        return $this->phone_otp_expires_at->isPast();
    }
}
