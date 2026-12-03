<?php

namespace App\Filament\Widgets;

use App\Enums\DeliveryStatus;
use App\Filament\Widgets\Concerns\ScopesDashboardToUser;
use App\Models\CertificateDelivery;
use Filament\Widgets\ChartWidget;

/**
 * Línea temporal de constancias enviadas en los últimos 12 meses (por fecha
 * de envío `sent_at`).
 */
class CertificatesSentPerMonthChart extends ChartWidget
{
    use ScopesDashboardToUser;

    protected ?string $heading = 'Constancias enviadas por mes';

    protected ?string $description = 'Últimos 12 meses, según la fecha de envío.';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $months = $this->lastMonths();
        $start = $months[0]->copy()->startOfMonth();

        $query = CertificateDelivery::query()
            ->where('status', DeliveryStatus::Sent)
            ->where('sent_at', '>=', $start);

        if (! $this->isAdmin()) {
            $query->whereHas('certificate.event', fn ($q) => $q->where('user_id', auth()->id()));
        }

        $counts = $query->get(['sent_at'])
            ->groupBy(fn (CertificateDelivery $delivery) => $delivery->sent_at->format('Y-m'));

        return [
            'datasets' => [
                [
                    'label' => 'Constancias enviadas',
                    'data' => collect($months)
                        ->map(fn ($month) => $counts->get($month->format('Y-m'))?->count() ?? 0)
                        ->all(),
                    'borderColor' => '#8b5cf6',
                    'backgroundColor' => 'rgba(139, 92, 246, 0.15)',
                    'tension' => 0.3,
                    'fill' => true,
                ],
            ],
            'labels' => collect($months)
                ->map(fn ($month) => $month->locale('es_MX')->translatedFormat('M Y'))
                ->all(),
        ];
    }
}
