<?php

use App\Models\Event;
use App\Models\Template;
use App\Services\CertificatePdf;

it('event belongs to template', function () {
    $template = Template::factory()->create(['name' => 'Estándar', 'file' => 'templates/estandar.jpg']);
    $event = Event::factory()->create(['template_id' => $template->id]);

    expect($event->template)->not->toBeNull()
        ->and($event->template->is($template))->toBeTrue()
        ->and($event->template->name)->toBe('Estándar');
});

it('certificate pdf renders with the selected template', function () {
    $template = Template::factory()->create(['file' => 'templates/estandar.jpg']);
    $event = Event::factory()->create(['template_id' => $template->id]);
    $cert = \App\Models\Certificate::factory()->for($event)->create();

    $bytes = app(CertificatePdf::class)->render($cert);

    expect($bytes)->toStartWith('%PDF');
});

it('certificate pdf falls back to estandar when template file is missing', function () {
    $template = Template::factory()->create(['file' => 'templates/no-existe.jpg']);
    $event = Event::factory()->create(['template_id' => $template->id]);
    $cert = \App\Models\Certificate::factory()->for($event)->create();

    $bytes = app(CertificatePdf::class)->render($cert);

    expect($bytes)->toStartWith('%PDF');
});
