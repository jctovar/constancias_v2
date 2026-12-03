<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Jobs\SendCertificateJob;
use App\Models\Certificate;
use App\Models\CertificateDelivery;
use App\Models\User;

/**
 * Punto de entrada para enviar una constancia por correo: crea una entrega en
 * estado Pending (historial) y encola el job que hace el envío real.
 */
class CertificateDispatcher
{
    /**
     * Crea la entrega pendiente y encola `SendCertificateJob`. El `$by`
     * opcional registra quién disparó el envío (para auditoría).
     */
    public function queue(Certificate $certificate, ?User $by = null): CertificateDelivery
    {
        $delivery = $certificate->deliveries()->create([
            'status' => DeliveryStatus::Pending,
            'triggered_by' => $by?->id,
        ]);

        SendCertificateJob::dispatch($delivery->id);

        return $delivery;
    }
}
