<?php

use App\Enums\DeliveryStatus;
use App\Enums\EventKind;
use App\Enums\Role;
use App\Models\Certificate;
use App\Models\CertificateDelivery;
use App\Models\Event;
use App\Models\Signer;
use App\Models\User;
use Illuminate\Database\QueryException;

it('keeps folios unique', function () {
    $event = Event::factory()->create();
    Certificate::factory()->for($event)->create(['folio' => '168154514078040266']);

    expect(fn () => Certificate::factory()->for($event)->create(['folio' => '168154514078040266']))
        ->toThrow(QueryException::class);
});

it('generates a uuid v4 folio for new certificates by default', function () {
    $c = Certificate::factory()->create();

    expect($c->folio)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
});

it('cascades deletes from event to certificates and deliveries', function () {
    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();
    CertificateDelivery::factory()->for($cert, 'certificate')->create();

    $event->delete();

    expect(Certificate::count())->toBe(0)->and(CertificateDelivery::count())->toBe(0);
});

it('uses legacy values for event kinds', function () {
    expect(EventKind::Certificate->value)->toBe(1)
        ->and(EventKind::Recognition->value)->toBe(2)
        ->and(EventKind::Degree->value)->toBe(3);
});

it('casts enums and relations', function () {
    $user = User::factory()->create(['role' => Role::Admin]);
    $event = Event::factory()->for($user)->create(['kind' => EventKind::Recognition]);
    $signer = Signer::factory()->create();
    $event->signers()->attach($signer, ['sort_order' => 1]);
    $cert = Certificate::factory()->for($event)->create();
    $delivery = CertificateDelivery::factory()->for($cert, 'certificate')->create(['status' => DeliveryStatus::Sent]);

    expect($user->fresh()->role)->toBe(Role::Admin)
        ->and($user->isAdmin())->toBeTrue()
        ->and($event->fresh()->kind)->toBe(EventKind::Recognition)
        ->and($event->user->is($user))->toBeTrue()
        ->and($event->signers)->toHaveCount(1)
        ->and($signer->events)->toHaveCount(1)
        ->and($cert->event->is($event))->toBeTrue()
        ->and($cert->deliveries->first()->status)->toBe(DeliveryStatus::Sent)
        ->and($delivery->certificate->is($cert))->toBeTrue();
});

it('allows nullable recipient email and keeps same email for different names in one event', function () {
    $event = Event::factory()->create();
    Certificate::factory()->for($event)->create(['recipient_name' => 'A', 'recipient_email' => null]);
    Certificate::factory()->for($event)->create(['recipient_name' => 'B', 'recipient_email' => 'x@y.mx']);
    Certificate::factory()->for($event)->create(['recipient_name' => 'C', 'recipient_email' => 'x@y.mx']);

    expect(Certificate::count())->toBe(3);
});

it('stores 18-digit legacy folios as strings without loss', function () {
    $c = Certificate::factory()->create(['folio' => '168154514078040266']);

    expect($c->fresh()->folio)->toBe('168154514078040266');
});
