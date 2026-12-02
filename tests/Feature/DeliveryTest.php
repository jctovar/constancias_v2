<?php

use App\Enums\DeliveryStatus;
use App\Jobs\SendCertificateJob;
use App\Mail\CertificateMail;
use App\Models\Certificate;
use App\Models\CertificateDelivery;
use App\Models\Event;
use App\Models\User;
use App\Services\CertificateDispatcher;
use App\Services\CertificatePdf;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

it('queue creates pending delivery and dispatches job', function () {
    Queue::fake();

    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();
    $user = User::factory()->create();

    $delivery = app(CertificateDispatcher::class)->queue($cert, $user);

    expect($delivery)->toBeInstanceOf(CertificateDelivery::class)
        ->and($delivery->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->triggered_by)->toBe($user->id);

    Queue::assertPushed(SendCertificateJob::class, fn ($job) => $job->deliveryId === $delivery->id);
});

it('job sends mail with pdf attachment and marks sent', function () {
    Mail::fake();

    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();
    $delivery = CertificateDelivery::create([
        'certificate_id' => $cert->id,
        'status' => DeliveryStatus::Pending,
    ]);

    $job = new SendCertificateJob($delivery->id);
    $job->handle();

    Mail::assertSent(CertificateMail::class, function (CertificateMail $mail) use ($cert) {
        return $mail->certificate->is($cert)
            && count($mail->attachments()) === 1;
    });

    $delivery->refresh();
    expect($delivery->status)->toBe(DeliveryStatus::Sent)
        ->and($delivery->sent_at)->not->toBeNull()
        ->and($delivery->attempts)->toBeGreaterThanOrEqual(1);
});

it('job failure marks failed with error message', function () {
    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();
    $delivery = CertificateDelivery::create([
        'certificate_id' => $cert->id,
        'status' => DeliveryStatus::Pending,
    ]);

    $mock = mock(CertificatePdf::class);
    $mock->shouldReceive('render')->andThrow(new \RuntimeException('boom'));
    app()->instance(CertificatePdf::class, $mock);

    $job = new SendCertificateJob($delivery->id);

    try {
        $job->handle();
    } catch (\Throwable $e) {
        // expected
    }
    $job->failed(new \RuntimeException('boom'));

    $delivery->refresh();
    expect($delivery->status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->error)->toContain('boom');
});

it('job on already sent delivery does not send again', function () {
    Mail::fake();

    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();
    $delivery = CertificateDelivery::create([
        'certificate_id' => $cert->id,
        'status' => DeliveryStatus::Sent,
        'sent_at' => now(),
    ]);

    $job = new SendCertificateJob($delivery->id);
    $job->handle();

    Mail::assertNothingSent();

    $delivery->refresh();
    expect($delivery->status)->toBe(DeliveryStatus::Sent);
});

it('scheduled command respects limit and skips sent', function () {
    Queue::fake();

    $event = Event::factory()->create(['auto_send' => true]);
    Certificate::factory()->for($event)->create();
    Certificate::factory()->for($event)->create();
    Certificate::factory()->for($event)->create();

    // already sent cert should be skipped
    $sentCert = Certificate::factory()->for($event)->create();
    $sentCert->deliveries()->create(['status' => DeliveryStatus::Sent, 'sent_at' => now()]);

    $this->artisan('constancias:dispatch-scheduled', ['--limit' => 2])
        ->assertSuccessful();

    Queue::assertPushed(SendCertificateJob::class, 2);
});

it('bulk action queues one job per certificate', function () {
    Queue::fake();

    $event = Event::factory()->create();
    $c1 = Certificate::factory()->for($event)->create();
    $c2 = Certificate::factory()->for($event)->create();

    $dispatcher = app(CertificateDispatcher::class);
    foreach ([$c1, $c2] as $cert) {
        $dispatcher->queue($cert);
    }

    expect(CertificateDelivery::count())->toBe(2);
    Queue::assertPushed(SendCertificateJob::class, 2);
});

it('resend creates new delivery row', function () {
    Queue::fake();

    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();

    $d1 = app(CertificateDispatcher::class)->queue($cert);
    $d2 = app(CertificateDispatcher::class)->queue($cert);

    expect(CertificateDelivery::where('certificate_id', $cert->id)->count())->toBe(2)
        ->and($d1->id)->not->toBe($d2->id);
});

it('recipient name is escaped in mail', function () {
    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create([
        'recipient_name' => '<script>alert(1)</script>',
    ]);

    $rendered = view('mail.certificate', ['certificate' => $cert])->render();

    expect($rendered)->not->toContain('<script>alert(1)</script>');
});
