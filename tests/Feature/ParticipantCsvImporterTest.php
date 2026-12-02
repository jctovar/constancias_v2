<?php

use App\Models\Certificate;
use App\Models\Event;
use App\Services\ParticipantCsvImporter;
use App\Services\ParsedCsv;

it('parses utf8 with bom', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "\xEF\xBB\xBF" . "María,m@x.com,Texto\n");

    $parsed = (new ParticipantCsvImporter())->parse($path);

    expect($parsed)->toBeInstanceOf(ParsedCsv::class)
        ->and($parsed->rows)->toHaveCount(1)
        ->and($parsed->rows[0]['name'])->toBe('María')
        ->and($parsed->rows[0]['email'])->toBe('m@x.com')
        ->and($parsed->rows[0]['custom_text'])->toBe('Texto')
        ->and($parsed->errors)->toBeEmpty();

    unlink($path);
});

it('parses latin1 file', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, iconv('UTF-8', 'ISO-8859-1', "José,j@x.com,T\n"));

    $parsed = (new ParticipantCsvImporter())->parse($path);

    expect($parsed->rows)->toHaveCount(1)
        ->and($parsed->rows[0]['name'])->toBe('José')
        ->and($parsed->errors)->toBeEmpty();

    unlink($path);
});

it('skips blank rows', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "A,a@x.com,T\n\n\nB,b@x.com,U\n");

    $parsed = (new ParticipantCsvImporter())->parse($path);

    expect($parsed->rows)->toHaveCount(2)
        ->and($parsed->errors)->toBeEmpty();

    unlink($path);
});

it('reports invalid email per line', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "A,not-an-email,T\nB,b@x.com,U\n");

    $parsed = (new ParticipantCsvImporter())->parse($path);

    expect($parsed->rows)->toHaveCount(1)
        ->and($parsed->errors)->toHaveKey(1)
        ->and($parsed->errors[1])->toContain('Correo');

    unlink($path);
});

it('allows same email with different name in same event', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "A,a@x.com,T\nB,a@x.com,U\n");

    $parsed = (new ParticipantCsvImporter())->parse($path);

    expect($parsed->rows)->toHaveCount(2)
        ->and($parsed->errors)->toBeEmpty();

    $event = Event::factory()->create();
    $created = (new ParticipantCsvImporter())->import($event, $parsed);

    expect($created)->toBe(2)
        ->and(Certificate::where('event_id', $event->id)->count())->toBe(2);

    unlink($path);
});

it('reports and does not create exact duplicate in event', function () {
    $event = Event::factory()->create();
    Certificate::factory()->for($event)->create([
        'recipient_name' => 'X',
        'recipient_email' => 'y@z.com',
        'custom_text' => 'T',
    ]);

    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "X,y@z.com,T\n");

    $parsed = (new ParticipantCsvImporter())->parse($path);
    $created = (new ParticipantCsvImporter())->import($event, $parsed);

    expect($created)->toBe(0)
        ->and(Certificate::where('event_id', $event->id)->count())->toBe(1);

    unlink($path);
});

it('rejects file over max size', function () {
    config(['constancias.csv_max_kb' => 1]);

    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, str_repeat('a', 2048));

    expect(fn () => (new ParticipantCsvImporter())->parse($path))
        ->toThrow(\RuntimeException::class);

    unlink($path);
});

it('creates certificates with unique uuids', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, "A,a@x.com,T\nB,b@x.com,U\nC,c@x.com,V\n");

    $parsed = (new ParticipantCsvImporter())->parse($path);
    $event = Event::factory()->create();
    $created = (new ParticipantCsvImporter())->import($event, $parsed);

    $certs = Certificate::where('event_id', $event->id)->get();

    expect($created)->toBe(3)
        ->and($certs)->toHaveCount(3)
        ->and($certs->pluck('folio')->unique())->toHaveCount(3);

    foreach ($certs as $cert) {
        expect($cert->folio)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i');
    }

    unlink($path);
});
