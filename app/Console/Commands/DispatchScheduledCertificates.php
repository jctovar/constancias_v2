<?php

namespace App\Console\Commands;

use App\Enums\DeliveryStatus;
use App\Models\Certificate;
use App\Services\CertificateDispatcher;
use Illuminate\Console\Command;

/**
 * Encola las constancias de eventos con `auto_send` que aún no tienen una
 * entrega en estado Sent. Se ejecuta cada 5 minutos vía el scheduler
 * (`routes/console.php`). `--limit` acota cuántas se encolan por pasada.
 */
class DispatchScheduledCertificates extends Command
{
    protected $signature = 'constancias:dispatch-scheduled {--limit=50}';

    protected $description = 'Encola las constancias pendientes de eventos con envío programado.';

    public function handle(CertificateDispatcher $dispatcher): int
    {
        $limit = (int) $this->option('limit');

        $certificates = Certificate::query()
            ->whereHas('event', fn ($q) => $q->where('auto_send', true))
            ->whereDoesntHave('deliveries', fn ($q) => $q->where('status', DeliveryStatus::Sent))
            ->limit($limit)
            ->get();

        foreach ($certificates as $certificate) {
            $dispatcher->queue($certificate);
        }

        $this->info("Encoladas {$certificates->count()} constancias.");

        return self::SUCCESS;
    }
}
