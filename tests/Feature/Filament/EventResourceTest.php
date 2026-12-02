<?php

use App\Enums\Role;
use App\Filament\Resources\EventResource\Pages\CreateEvent;
use App\Filament\Resources\EventResource\Pages\ListEvents;
use App\Models\Event;
use App\Models\User;
use Livewire\Livewire;

it('user sees only own events', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $own = Event::factory()->for($user)->create(['name' => 'Evento propio']);
    $foreign = Event::factory()->for($other)->create(['name' => 'Evento ajeno']);

    $this->actingAs($user);

    Livewire::test(ListEvents::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign])
        ->assertTableColumnDoesNotExist('user.name');
});

it('admin sees all events and owner column', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $first = Event::factory()->for(User::factory()->create())->create(['name' => 'Evento uno']);
    $second = Event::factory()->for(User::factory()->create())->create(['name' => 'Evento dos']);

    $this->actingAs($admin);

    Livewire::test(ListEvents::class)
        ->assertCanSeeTableRecords([$first, $second])
        ->assertTableColumnVisible('user.name');
});

it('event requires name date email', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(CreateEvent::class)
        ->call('create')
        ->assertHasFormErrors(['name', 'event_date', 'contact_email']);
});

it('user event gets current user id', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(CreateEvent::class)
        ->fillForm([
            'name' => 'Jornada de prueba',
            'event_date' => '2026-03-15',
            'contact_email' => 'contacto@example.mx',
            'body_text' => '<p>Texto de la constancia</p>',
            'user_id' => $other->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $event = Event::query()->first();

    expect($event)->not->toBeNull()
        ->and($event->user_id)->toBe($user->id);
});
