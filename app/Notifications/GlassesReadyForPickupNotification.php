<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Models\LabOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GlassesReadyForPickupNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly LabOrder $labOrder,
        public readonly float $remainingBalance = 0.0,
        public readonly ?string $invoiceNumber = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frameLabel = $this->labOrder->frame
            ? "{$this->labOrder->frame->brand} {$this->labOrder->frame->model_name}"
            : 'your custom eyewear';

        $mail = (new MailMessage)
            ->subject("Your prescribed glasses are ready for pickup (#{$this->labOrder->order_number})")
            ->greeting('Hello ' . ($notifiable->name ?? 'Patient') . ',')
            ->line("Great news! Your prescribed glasses ({$frameLabel}, Order #{$this->labOrder->order_number}) have been delivered by our optical supplier and are now ready for patient pickup at M.O.A Optical Clinic.");

        if ($this->remainingBalance > 0) {
            $formattedBalance = 'PHP ' . number_format($this->remainingBalance, 2);
            $mail->line("Remaining pickup balance due: {$formattedBalance}" . ($this->invoiceNumber ? " (Invoice #{$this->invoiceNumber})" : '') . '. Please bring this remaining 50% balance when claiming your glasses.');
        } else {
            $mail->line('Your invoice is already settled in full. Simply present your patient name or order number at the clinic desk.');
        }

        return $mail->action('View Eyewear Order Status', url('/dashboard'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $balanceText = $this->remainingBalance > 0
            ? ' Remaining balance due on pickup: ₱' . number_format($this->remainingBalance, 2) . '.'
            : ' Paid in full.';

        return [
            'lab_order_id' => $this->labOrder->id,
            'order_number' => $this->labOrder->order_number,
            'status' => LabOrder::STATUS_READY_FOR_PICKUP,
            'title' => 'Glasses Ready for Pickup',
            'message' => "Your eyewear order #{$this->labOrder->order_number} is ready for pickup at M.O.A Optical Clinic.{$balanceText}",
            'remaining_balance' => round($this->remainingBalance, 2),
        ];
    }

    public static function resolveBalanceForOrder(LabOrder $labOrder): array
    {
        $invoice = $labOrder->invoices()
            ->where('payment_status', '!=', Invoice::STATUS_REFUNDED)
            ->latest('id')
            ->first();

        return [
            'balance' => $invoice ? $invoice->remainingBalance() : 0.0,
            'invoice_number' => $invoice?->invoice_number,
        ];
    }
}
