<?php

namespace App\Filament\Widgets;

use App\Enums\DeliveryStatus;
use App\Filament\Widgets\Concerns\ScopesDashboardToUser;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Tarjetas resumen: constancias totales, enviadas, pendientes y eventos,
 * siempre acotadas a los datos que el usuario puede ver.
 */
class StatsOverview extends StatsOverviewWidget
{
    use ScopesDashboardToUser;

    protected function getStats(): array
    {
        $total = (clone $this->certificateQuery())->count();
        $sent = (clone $this->certificateQuery())
            ->whereHas('deliveries', fn ($q) => $q->where('status', DeliveryStatus::Sent))
            ->count();
        $events = (clone $this->eventQuery())->count();

        return [
            Stat::make('Constancias', $total)
                ->description('Total de constancias')
                ->icon('heroicon-o-document-text')
                ->color('primary'),
            Stat::make('Enviadas', $sent)
                ->description('Con entrega enviada')
                ->icon('heroicon-o-paper-airplane')
                ->color('success'),
            Stat::make('Pendientes', max($total - $sent, 0))
                ->description('Sin envío completado')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Eventos', $events)
                ->description('Eventos registrados')
                ->icon('heroicon-o-calendar-days')
                ->color('info'),
        ];
    }
}
