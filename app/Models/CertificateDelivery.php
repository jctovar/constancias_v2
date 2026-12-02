<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Database\Factories\CertificateDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['certificate_id', 'status', 'attempts', 'error', 'sent_at', 'triggered_by'])]
class CertificateDelivery extends Model
{
    /** @use HasFactory<CertificateDeliveryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'sent_at' => 'datetime',
        ];
    }

    public function certificate(): BelongsTo
    {
        return $this->belongsTo(Certificate::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
