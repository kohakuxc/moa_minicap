<?php

namespace App\Notifications\Concerns;

use Illuminate\Notifications\Messages\MailMessage;

trait BuildsOtpVerificationMail
{
    protected function buildOtpVerificationMail(
        string $subject,
        string $name,
        string $introLine,
        string $verificationUrl,
        int $linkExpiresInMinutes,
        ?string $emailOtp,
        int $otpExpiresInMinutes,
        string $closingLine,
    ): MailMessage {
        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting("Hello {$name},")
            ->line($introLine);

        if ($emailOtp !== null && $emailOtp !== '') {
            $mail->line("Your 6-digit email verification code is: **{$emailOtp}**")
                ->line("Enter this code on the verification page within {$otpExpiresInMinutes} minutes. If the button below fails to load on your network, use this code instead.");
        }

        return $mail
            ->action('Verify Email Address', $verificationUrl)
            ->line("The verification link will expire in {$linkExpiresInMinutes} minutes.")
            ->line($closingLine);
    }
}
