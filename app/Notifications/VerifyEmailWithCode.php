<?php

namespace App\Notifications;

use App\Notifications\Concerns\BuildsOtpVerificationMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailWithCode extends Notification
{
    use BuildsOtpVerificationMail;
    use Queueable;

    public function __construct(
        public string $name,
        public string $verificationUrl,
        public string $emailOtp,
        public int $otpExpiresInMinutes = 15,
        public int $linkExpiresInMinutes = 60,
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

        return $this->buildOtpVerificationMail(
            subject: "Verify your {$appName} email address",
            name: $this->name,
            introLine: "Please verify your email address before accessing {$appName} patient records.",
            verificationUrl: $this->verificationUrl,
            linkExpiresInMinutes: $this->linkExpiresInMinutes,
            emailOtp: $this->emailOtp,
            otpExpiresInMinutes: $this->otpExpiresInMinutes,
            closingLine: 'If you did not request this verification, you can safely ignore this email.',
        );
    }
}
