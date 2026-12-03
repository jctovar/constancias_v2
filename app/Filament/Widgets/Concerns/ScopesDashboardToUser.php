<?php

namespace App\Filament\Widgets\Concerns;

use App\Models\Certificate;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Comparte el alcance por usuario entre los widgets del panel de control:
 * un usuario regular solo ve datos de sus propios eventos; el admin lo ve todo.
 */
trait ScopesDashboardToUser
{
    protected function isAdmin(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    protected function eventQuery(): Builder
    {
        $query = Event::query();

        if (! $this->isAdmin()) {
            $query->where('user_id', auth()->id());
        }

        return $query;
    }

    protected function certificateQuery(): Builder
    {
        $query = Certificate::query();

        if (! $this->isAdmin()) {
            $query->whereHas('event', fn (Builder $event) => $event->where('user_id', auth()->id()));
        }

        return $query;
    }

    /** @return array<int, Carbon> los últimos $count meses, del más antiguo al más reciente. */
    protected function lastMonths(int $count = 12): array
    {
        $months = [];

        for ($i = $count - 1; $i >= 0; $i--) {
            $months[] = now()->startOfMonth()->subMonths($i);
        }

        return $months;
    }
}
