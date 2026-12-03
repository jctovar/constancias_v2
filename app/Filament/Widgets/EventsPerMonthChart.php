<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\ScopesDashboardToUser;
use App\Models\Event;
use Filament\Widgets\ChartWidget;

/**
 * Barras con la cantidad de eventos por mes (según `event_date`) en los
 * últimos 12 meses.
 */
class EventsPerMonthChart extends ChartWidget
{
    use ScopesDashboardToUser;

    protected ?string $heading = 'Eventos por mes';

    protected ?string $description = 'Últimos 12 meses, según la fecha del evento.';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $months = $this->lastMonths();
        $start = $months[0]->copy()->startOfMonth();

        $counts = $this->eventQuery()
            ->where('event_date', '>=', $start)
            ->get(['event_date'])
            ->groupBy(fn (Event $event) => $event->event_date->format('Y-m'));

        return [
            'datasets' => [
                [
                    'label' => 'Eventos',
                    'data' => collect($months)
                        ->map(fn ($month) => $counts->get($month->format('Y-m'))?->count() ?? 0)
                        ->all(),
                    'backgroundColor' => 'rgba(56, 189, 248, 0.7)',
                    'borderColor' => '#0ea5e9',
                    'borderRadius' => 6,
                ],
            ],
            'labels' => collect($months)
                ->map(fn ($month) => $month->locale('es_MX')->translatedFormat('M Y'))
                ->all(),
        ];
    }
}
