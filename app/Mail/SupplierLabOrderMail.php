<?php

namespace App\Mail;

use App\Models\LabOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SupplierLabOrderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly LabOrder $labOrder
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[M.O.A Optical Clinic] Frame & Specialty Lens Request — {$this->labOrder->order_number}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.supplier-lab-order',
        );
    }
}
