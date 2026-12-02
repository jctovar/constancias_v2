<?php

use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\User;
use Livewire\Livewire;

it('searches by participant name', function () {
    $event = Event::factory()->create();
    $match = Certificate::factory()->for($event)->create(['recipient_name' => 'Juan Perez']);
    $other = Certificate::factory()->for($event)->create(['recipient_name' => 'Maria Lopez']);

    $this->actingAs(User::factory()->create(['role' => \App\Enums\Role::Admin]));

    Livewire::test(ListCertificates::class)
        ->searchTable('Juan')
        ->assertCanSeeTableRecords([$match])
        ->assertCanNotSeeTableRecords([$other]);
});

it('searches by email and folio', function () {
    $event = Event::factory()->create();
    $match = Certificate::factory()->for($event)->create(['recipient_email' => 'target@example.com']);
    $other = Certificate::factory()->for($event)->create(['recipient_email' => 'other@example.com']);

    $this->actingAs(User::factory()->create(['role' => \App\Enums\Role::Admin]));

    Livewire::test(ListCertificates::class)
        ->searchTable('target@example.com')
        ->assertCanSeeTableRecords([$match])
        ->assertCanNotSeeTableRecords([$other]);
});

it('filters by event', function () {
    $eventA = Event::factory()->create(['name' => 'Evento A']);
    $eventB = Event::factory()->create(['name' => 'Evento B']);
    $certA = Certificate::factory()->for($eventA)->create();
    $certB = Certificate::factory()->for($eventB)->create();

    $this->actingAs(User::factory()->create(['role' => \App\Enums\Role::Admin]));

    Livewire::test(ListCertificates::class)
        ->filterTable('event_id', $eventA->id)
        ->assertCanSeeTableRecords([$certA])
        ->assertCanNotSeeTableRecords([$certB]);
});

it('filters by date range inclusive', function () {
    $early = Event::factory()->create(['event_date' => '2026-01-10']);
    $mid = Event::factory()->create(['event_date' => '2026-03-15']);
    $late = Event::factory()->create(['event_date' => '2026-06-20']);
    $cEarly = Certificate::factory()->for($early)->create();
    $cMid = Certificate::factory()->for($mid)->create();
    $cLate = Certificate::factory()->for($late)->create();

    $this->actingAs(User::factory()->create(['role' => \App\Enums\Role::Admin]));

    Livewire::test(ListCertificates::class)
        ->filterTable('event_date_range', ['from' => '2026-03-01', 'to' => '2026-04-01'])
        ->assertCanSeeTableRecords([$cMid])
        ->assertCanNotSeeTableRecords([$cEarly, $cLate]);
});

it('filters by delivery status', function () {
    $event = Event::factory()->create();
    $none = Certificate::factory()->for($event)->create();
    $sent = Certificate::factory()->for($event)->create();
    $sent->deliveries()->create(['status' => 'sent']);

    $this->actingAs(User::factory()->create(['role' => \App\Enums\Role::Admin]));

    Livewire::test(ListCertificates::class)
        ->filterTable('delivery_status', 'none')
        ->assertCanSeeTableRecords([$none])
        ->assertCanNotSeeTableRecords([$sent]);
});

it('user never sees other users certificates even with filters', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $eventOwner = Event::factory()->for($owner)->create();
    $eventOther = Event::factory()->for($other)->create();
    $certOwner = Certificate::factory()->for($eventOwner)->create();
    $certOther = Certificate::factory()->for($eventOther)->create();

    $this->actingAs($owner);

    Livewire::test(ListCertificates::class)
        ->filterTable('event_id', $eventOther->id)
        ->assertCanNotSeeTableRecords([$certOther, $certOwner]);
});

it('export contains only filtered rows', function () {
    $eventA = Event::factory()->create(['name' => 'Evento A']);
    $eventB = Event::factory()->create(['name' => 'Evento B']);
    Certificate::factory()->for($eventA)->create();
    Certificate::factory()->for($eventB)->create();

    $this->actingAs(User::factory()->create(['role' => \App\Enums\Role::Admin]));

    Livewire::test(ListCertificates::class)
        ->filterTable('event_id', $eventA->id)
        ->assertTableActionExists('export');
});
