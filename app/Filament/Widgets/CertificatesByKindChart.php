<?php

namespace App\Filament\Widgets;

use App\Enums\EventKind;
use App\Filament\Widgets\Concerns\ScopesDashboardToUser;
use App\Models\Certificate;
use Filament\Widgets\ChartWidget;

/**
 * Dona con la distribución de constancias por tipo de evento
 * (Constancia / Reconocimiento / Titulación).
 */
class CertificatesByKindChart extends ChartWidget
{
    use ScopesDashboardToUser;

    protected ?string $heading = 'Constancias por tipo';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $rows = Certificate::query()
            ->join('events', 'events.id', '=', 'certificates.event_id')
            ->when(! $this->isAdmin(), fn ($q) => $q->where('events.user_id', auth()->id()))
            ->selectRaw('events.kind as kind, COUNT(*) as total')
            ->groupBy('events.kind')
            ->pluck('total', 'kind');

        $colors = ['#a78bfa', '#f9a8d4', '#6ee7b7'];

        $labels = [];
        $data = [];

        foreach (EventKind::cases() as $index => $kind) {
            $labels[] = $kind->label();
            $data[] = (int) ($rows[$kind->value] ?? 0);
        }

        return [
            'datasets' => [
                [
                    'label' => 'Constancias',
                    'data' => $data,
                    'backgroundColor' => array_slice($colors, 0, count($labels)),
                    'borderWidth' => 0,
                ],
            ],
            'labels' => $labels,
        ];
    }
}
