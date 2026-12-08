<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Models\RecallAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FollowUpReminderNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly RecallAlert $recallAlert,
        public readonly ?Appointment $appointment = null,
        public readonly bool $isAutoBooked = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $patientName = $notifiable->name ?? 'Patient';
        $dueLabel = $this->recallAlert->due_date
            ? $this->recallAlert->due_date->format('l, M j, Y')
            : 'in 3 months';
        $serviceLabel = $this->recallAlert->service_name ?: '3-Month Eyewear & Vision Follow-Up';

        if ($this->appointment && $this->appointment->starts_at) {
            $scheduleLabel = $this->appointment->starts_at->format('l, M j, Y \a\t g:i A');
            $subject = $this->isAutoBooked
                ? "Your 3-Month Eyewear Follow-Up Is Scheduled ({$this->appointment->starts_at->format('M j, Y')})"
                : "Follow-Up Appointment Reminder — {$this->appointment->starts_at->format('M j, Y')}";

            $mail = (new MailMessage)
                ->subject($subject)
                ->greeting("Hello {$patientName},")
                ->line($this->isAutoBooked
                    ? "Thank you for claiming your eyewear! Because new glasses need an adaptation check and lens/prescription verification every 3 months, your {$serviceLabel} has been automatically scheduled."
                    : "This is a reminder for your upcoming 3-month {$serviceLabel} at M.O.A Optical Clinic.")
                ->line("Scheduled Visit: {$scheduleLabel}")
                ->line('Status: Confirmed — please arrive 30 minutes prior to your appointment for check-in.');

            if (filled($this->recallAlert->notes)) {
                $mail->line('Clinical Note: ' . trim($this->recallAlert->notes));
            }

            return $mail->action('View Upcoming Appointments', url('/appointments/upcoming'));
        }

        $mail = (new MailMessage)
            ->subject('3-Month Vision & Eyewear Follow-Up Reminder — M.O.A Optical Clinic')
            ->greeting("Hello {$patientName},")
            ->line("It is time to plan your 3-month {$serviceLabel} at M.O.A Optical Clinic so our optometrist can check your visual comfort, lens alignment, and eye health.")
            ->line("Target Return Date: {$dueLabel}");

        if (filled($this->recallAlert->notes)) {
            $mail->line('Note: ' . trim($this->recallAlert->notes));
        }

        return $mail
            ->line('You can reserve your 3-month follow-up in one click from your Patient Portal.')
            ->action('Book Follow-Up on Patient Portal', url('/dashboard'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $scheduleText = $this->appointment?->starts_at
            ? $this->appointment->starts_at->format('M j, Y · g:i A')
            : null;
        $dueText = $this->recallAlert->due_date
            ? $this->recallAlert->due_date->format('M j, Y')
            : 'in 3 months';

        $message = $scheduleText
            ? ($this->isAutoBooked
                ? "Your 3-month eyewear follow-up has been automatically scheduled for {$scheduleText}."
                : "Reminder: Your 3-month follow-up appointment is set for {$scheduleText}.")
            : "Your 3-month vision & eyewear follow-up is due on {$dueText}. Visit your Patient Portal to confirm your return slot.";

        return [
            'recall_alert_id' => $this->recallAlert->id,
            'appointment_id' => $this->appointment?->id,
            'due_date' => $this->recallAlert->due_date?->toDateString(),
            'title' => $scheduleText ? '3-Month Follow-Up Scheduled' : '3-Month Follow-Up Due',
            'message' => $message,
        ];
    }
}
