<?php

use App\Enums\Role;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\CertificatesByKindChart;
use App\Filament\Widgets\CertificatesSentPerMonthChart;
use App\Filament\Widgets\EventsPerMonthChart;
use App\Filament\Widgets\StatsOverview;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\User;
use Livewire\Livewire;

it('dashboard page renders without errors', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $event = Event::factory()->create();
    Certificate::factory()->for($event)->create();

    $this->actingAs($admin);

    Livewire::test(Dashboard::class)->assertOk();
});

it('chart and stats widgets render their headings', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $event = Event::factory()->create();
    Certificate::factory()->for($event)->create();

    $this->actingAs($admin);

    Livewire::test(StatsOverview::class)->assertSee('Constancias');
    Livewire::test(CertificatesSentPerMonthChart::class)->assertSee('Constancias enviadas por mes');
    Livewire::test(EventsPerMonthChart::class)->assertSee('Eventos por mes');
    Livewire::test(CertificatesByKindChart::class)->assertSee('Constancias por tipo');
});

it('dashboard stats are scoped to the current user', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $ownEvent = Event::factory()->for($owner)->create();
    $otherEvent = Event::factory()->for($other)->create();

    Certificate::factory()->for($ownEvent)->create();
    Certificate::factory()->for($otherEvent)->create();
    Certificate::factory()->for($otherEvent)->create();

    $this->actingAs($owner);

    $widget = app(StatsOverview::class);
    $getStats = new ReflectionMethod($widget, 'getStats');
    $getStats->setAccessible(true);

    /** @var array $stats */
    $stats = $getStats->invoke($widget);

    // Orden: [Constancias, Enviadas, Pendientes, Eventos]
    expect($stats[0]->getValue())->toBe(1)
        ->and($stats[3]->getValue())->toBe(1);
});
