<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Jobs\SendCertificateJob;
use App\Models\Certificate;
use App\Models\CertificateDelivery;
use App\Models\User;

class CertificateDispatcher
{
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
