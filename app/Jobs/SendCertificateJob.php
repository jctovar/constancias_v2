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

class SendCertificateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $delivery = CertificateDelivery::with('certificate.event')->findOrFail($this->deliveryId);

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
