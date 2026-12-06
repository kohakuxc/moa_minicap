<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentStatusNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Appointment $appointment,
        public readonly string $outcome,
        public readonly ?string $reason = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $schedule = $this->appointment->starts_at
            ? $this->appointment->starts_at->format('l, M j, Y \a\t g:i A')
            : 'your scheduled date';

        if ($this->outcome === 'confirmed') {
            return (new MailMessage)
                ->subject('Your M.O.A appointment has been approved')
                ->greeting('Hello ' . ($notifiable->name ?? 'Patient') . ',')
                ->line("Good news! Your appointment request for {$this->appointment->service} on {$schedule} has been approved and added to our Awaiting Arrivals schedule.")
                ->line('Please arrive 30 minutes before your scheduled time for front-desk check-in.')
                ->action('View Scheduled Appointments', url('/appointments/upcoming'));
        }

        $mail = (new MailMessage)
            ->subject('Update on your M.O.A appointment request')
            ->greeting('Hello ' . ($notifiable->name ?? 'Patient') . ',')
            ->line("We're sorry, your appointment request for {$this->appointment->service} on {$schedule} has been cancelled.");

        if (filled($this->reason)) {
            $mail->line('Cancellation reason: ' . trim($this->reason));
        }

        return $mail
            ->line('You may book a new available time slot anytime from your patient portal.')
            ->action('Book Another Appointment', url('/appointments/create'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $schedule = $this->appointment->starts_at
            ? $this->appointment->starts_at->format('M j, Y · g:i A')
            : null;

        if ($this->outcome === 'confirmed') {
            return [
                'appointment_id' => $this->appointment->id,
                'status' => 'confirmed',
                'title' => 'Appointment Approved',
                'message' => "Your {$this->appointment->service} appointment" . ($schedule ? " on {$schedule}" : '') . ' has been approved. See you at the clinic!',
                'reason' => null,
                'service' => $this->appointment->service,
                'starts_at' => $this->appointment->starts_at?->toIso8601String(),
            ];
        }

        return [
            'appointment_id' => $this->appointment->id,
            'status' => 'cancelled',
            'title' => 'Appointment Request Cancelled',
            'message' => "Your {$this->appointment->service} request" . ($schedule ? " for {$schedule}" : '') . ' was cancelled.',
            'reason' => filled($this->reason) ? trim($this->reason) : null,
            'service' => $this->appointment->service,
            'starts_at' => $this->appointment->starts_at?->toIso8601String(),
        ];
    }
}
