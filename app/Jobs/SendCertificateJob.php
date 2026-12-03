<?php

namespace App\Jobs;

use App\Enums\DeliveryStatus;
use App\Mail\CertificateMail;
use App\Models\CertificateDelivery;
use App\Services\CertificatePdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Genera el PDF de la constancia y lo envía por correo, actualizando el
 * historial de entrega. Es idempotente: si la entrega ya está en Sent, no
 * reenvía. Los reintentos (3, con backoff 60/300 s) los controla la cola.
 */
class SendCertificateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $delivery = CertificateDelivery::with('certificate.event')->findOrFail($this->deliveryId);

        // Idempotencia: un job reencolado no debe volver a enviar un correo ya entregado.
        if ($delivery->status === DeliveryStatus::Sent) {
            return;
        }

        $certificate = $delivery->certificate;

        $pdfBytes = app(CertificatePdf::class)->render($certificate);

        Mail::to($certificate->recipient_email)
            ->bcc('constancias@iztacala.unam.mx')
            ->send(new CertificateMail($certificate, $pdfBytes));

        $delivery->update([
            'status' => DeliveryStatus::Sent,
            'sent_at' => now(),
            'attempts' => $delivery->attempts + 1,
        ]);
    }

    /**
     * Se invoca cuando la cola agota los reintentos: marca la entrega como
     * Failed y guarda el mensaje de error para diagnóstico.
     */
    public function failed(\Throwable $exception): void
    {
        $delivery = CertificateDelivery::find($this->deliveryId);

        if ($delivery === null) {
            return;
        }

        $delivery->update([
            'status' => DeliveryStatus::Failed,
            'error' => $exception->getMessage(),
            'attempts' => $delivery->attempts + 1,
        ]);
    }
}
