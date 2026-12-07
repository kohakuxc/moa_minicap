<?php

namespace App\Services;

use App\Mail\SupplierLabOrderMail;
use App\Models\AuditLog;
use App\Models\LabOrder;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SupplierOrderNotifier
{
    /**
     * Send the supplier lab-order request email directly and stamp supplier_notified_at on success.
     *
     * @return array{sent: bool, recipient: ?string, error: ?string}
     */
    public function sendOrderEmail(LabOrder $labOrder, ?User $actor = null, ?string $overrideEmail = null): array
    {
        $labOrder->loadMissing(['patient', 'frame', 'prescription.examination.prescriptions', 'optician', 'supplier']);

        $recipient = trim((string) ($overrideEmail ?? $labOrder->supplier_email ?? $labOrder->supplier?->email ?? ''));
        if ($recipient === '') {
            return [
                'sent' => false,
                'recipient' => null,
                'error' => 'No supplier email address is configured for this order.',
            ];
        }

        if ($recipient !== $labOrder->supplier_email) {
            $labOrder->update(['supplier_email' => $recipient]);
        }

        try {
            Mail::to($recipient)->send(new SupplierLabOrderMail($labOrder));
            $labOrder->update(['supplier_notified_at' => now()]);

            if ($actor) {
                AuditLog::record($actor, 'lab_order.supplier_emailed:' . $recipient, $labOrder);
            }

            return [
                'sent' => true,
                'recipient' => $recipient,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('Failed to send supplier lab order email.', [
                'lab_order_id' => $labOrder->id,
                'recipient' => $recipient,
                'error' => $e->getMessage(),
            ]);

            return [
                'sent' => false,
                'recipient' => $recipient,
                'error' => $e->getMessage(),
            ];
        }
    }
}
