<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * Panel de control con los widgets de estadísticas y gráficas (Chart.js).
 * Los widgets se registran en `AdminPanelProvider::widgets()`.
 */
class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Panel de control';

    public function getColumns(): int|array
    {
        return 2;
    }
}
