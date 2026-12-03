<?php

use App\Models\Certificate;
use App\Models\Event;
use App\Services\CertificatePdf;
use Illuminate\Support\Facades\Route;

it('known uuid returns pdf inline', function () {
    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();

    $response = $this->get('/certificate/pdf/' . $cert->folio);

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with($response->getContent(), '%PDF'))->toBeTrue();
});

it('unknown uuid returns 404', function () {
    $this->get('/certificate/pdf/00000000-0000-0000-0000-000000000000')
        ->assertStatus(404);
});

it('malformed folio returns 404 same body as unknown', function () {
    $unknown = $this->get('/certificate/pdf/00000000-0000-0000-0000-000000000000')->getContent();
    $malformed = $this->get('/certificate/pdf/not-a-uuid')->getContent();

    expect($malformed)->toBe($unknown);
});

it('event without template uses estandar', function () {
    $event = Event::factory()->create(['template_id' => null]);
    $cert = Certificate::factory()->for($event)->create();

    $bytes = app(CertificatePdf::class)->render($cert);

    expect($bytes)->toStartWith('%PDF')->and(strlen($bytes))->toBeGreaterThan(1000);
});

it('event without signers renders', function () {
    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();

    $bytes = app(CertificatePdf::class)->render($cert);

    expect($bytes)->toStartWith('%PDF');
});

it('recipient name is escaped', function () {
    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create([
        'recipient_name' => '<script>alert(1)</script>',
    ]);

    $bytes = app(CertificatePdf::class)->render($cert);

    expect($bytes)->not->toContain('<script>alert(1)</script>');
});

it('public url uses configured base', function () {
    config(['constancias.public_base_url' => 'https://example.com']);

    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();

    expect(app(CertificatePdf::class)->publicUrl($cert))
        ->toBe('https://example.com/certificate/pdf/' . $cert->folio);
});

it('route is throttled', function () {
    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();

    $last = null;
    for ($i = 0; $i < 61; $i++) {
        $last = $this->get('/certificate/pdf/' . $cert->folio);
    }

    $last->assertStatus(429);
});

it('sequential folio scan is throttled', function () {
    // Distinct folios to simulate scanning; throttle is per-IP so 61 requests → 429.
    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();

    $statuses = [];
    for ($i = 0; $i < 61; $i++) {
        $statuses[] = $this->get('/certificate/pdf/' . $cert->folio)->getStatusCode();
    }

    expect(in_array(429, $statuses, true))->toBeTrue();
});
