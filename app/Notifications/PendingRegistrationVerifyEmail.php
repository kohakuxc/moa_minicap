<?php

namespace App\Notifications;

use App\Notifications\Concerns\BuildsOtpVerificationMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PendingRegistrationVerifyEmail extends Notification
{
    use BuildsOtpVerificationMail;
    use Queueable;

    public function __construct(
        public string $name,
        public string $verificationUrl,
        public int $expiresInMinutes = 60,
        public ?string $emailOtp = null,
        public int $otpExpiresInMinutes = 15,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appName = config('app.name', 'M.O.A');

        $closingLine = config('services.sms.otp_enabled', false)
            ? 'Your account will not be created until both your email and mobile number are verified.'
            : 'Your account will not be created until you verify your email address.';

        return $this->buildOtpVerificationMail(
            subject: "Verify your {$appName} registration email",
            name: $this->name,
            introLine: "Please verify your email address to continue setting up your {$appName} patient account.",
            verificationUrl: $this->verificationUrl,
            linkExpiresInMinutes: $this->expiresInMinutes,
            emailOtp: $this->emailOtp,
            otpExpiresInMinutes: $this->otpExpiresInMinutes,
            closingLine: $closingLine,
        );
    }
}
