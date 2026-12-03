<?php

namespace App\Mail;

use App\Models\Certificate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo de entrega de constancia: texto institucional + PDF adjunto
 * (`{folio}.pdf`). El remitente y el BCC son la cuenta institucional.
 */
class CertificateMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Certificate $certificate,
        public string $pdfBytes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address('constancias@iztacala.unam.mx', 'Constancias de la FES Iztacala'),
            subject: 'Envío de constancia para '.$this->certificate->recipient_name,
            bcc: ['constancias@iztacala.unam.mx'],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.certificate');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->pdfBytes, $this->certificate->folio.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
