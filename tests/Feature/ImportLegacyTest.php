<?php

use App\Enums\DeliveryStatus;
use App\Enums\EventKind;
use App\Enums\Role;
use App\Legacy\LegacyImporter;
use App\Models\Certificate;
use App\Models\CertificateDelivery;
use App\Models\Event;
use App\Models\Signer;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['database.connections.legacy' => [
        'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'legacy_', 'foreign_key_constraints' => false,
    ]]);
    DB::purge('legacy');

    $s = Schema::connection('legacy');
    $s->create('accounts', function (Blueprint $t) {
        $t->integer('account_id')->primary();
        $t->string('account_name');
        $t->string('account_password');
        $t->string('account_email');
        $t->string('account_status');
        $t->integer('role_id');
        $t->string('account_timestamp');
    });
    $s->create('events', function (Blueprint $t) {
        $t->integer('event_id')->primary();
        $t->integer('account_id');
        $t->string('event_name');
        $t->text('event_text');
        $t->integer('event_options')->nullable();
        $t->string('event_date');
        $t->string('event_email');
        $t->string('event_uuid');
        $t->string('event_template');
        $t->string('event_send');
        $t->integer('event_footer');
        $t->string('event_timestamp');
    });
    $s->create('signatures', function (Blueprint $t) {
        $t->integer('sign_id')->primary();
        $t->string('sign_name');
        $t->string('sign_job');
        $t->string('sign_email');
        $t->string('sign_timestamp');
    });
    $s->create('events_signatures', function (Blueprint $t) {
        $t->integer('sign_id');
        $t->integer('event_id');
        $t->integer('priority');
    });
    $s->create('certificates', function (Blueprint $t) {
        $t->integer('certificate_id')->primary();
        $t->integer('event_id');
        $t->string('certificate_username');
        $t->string('certificate_email');
        $t->text('certificate_text');
        $t->integer('certificate_notification')->default(0);
        $t->string('certificate_uuid');
        $t->string('certificate_timestamp');
    });

    $L = DB::connection('legacy');
    $L->table('accounts')->insert([
        ['account_id' => 1, 'account_name' => 'Admin Uno', 'account_password' => md5('admin1'), 'account_email' => 'Admin@Example.mx', 'account_status' => 'Habilitado', 'role_id' => 1, 'account_timestamp' => '2024-07-23 20:38:10'],
        ['account_id' => 8, 'account_name' => 'Usuaria Ocho', 'account_password' => md5('usuaria8'), 'account_email' => 'ocho@example.mx', 'account_status' => 'Habilitado', 'role_id' => 2, 'account_timestamp' => '2021-06-09 08:45:36'],
        ['account_id' => 9, 'account_name' => 'Cuenta Rara', 'account_password' => 'abc12345', 'account_email' => 'rara@example.mx', 'account_status' => 'Habilitado', 'role_id' => 2, 'account_timestamp' => '2021-06-09 08:45:36'],
        ['account_id' => 10, 'account_name' => 'Cuenta Baja', 'account_password' => md5('baja'), 'account_email' => 'baja@example.mx', 'account_status' => 'Deshabilitado', 'role_id' => 2, 'account_timestamp' => '2020-01-01 00:00:00'],
    ]);
    $L->table('events')->insert([
        ['event_id' => 1, 'account_id' => 8, 'event_name' => ' Curso A ', 'event_text' => '<p>Texto</p>', 'event_options' => 2, 'event_date' => '2013-09-25', 'event_email' => 'contacto@example.mx', 'event_uuid' => 'e1', 'event_template' => 'rosa.png', 'event_send' => 'Envio programado', 'event_footer' => 2, 'event_timestamp' => '2021-06-14 11:26:52'],
        ['event_id' => 2, 'account_id' => 0, 'event_name' => 'Curso B', 'event_text' => '<p>Otro</p>', 'event_options' => null, 'event_date' => '2014-02-19', 'event_email' => '', 'event_uuid' => 'e2', 'event_template' => '', 'event_send' => 'No enviar', 'event_footer' => 1, 'event_timestamp' => '2021-06-14 11:26:52'],
    ]);
    $L->table('signatures')->insert([
        ['sign_id' => 1, 'sign_name' => 'DR. UNO', 'sign_job' => 'Coordinador<BR>General', 'sign_email' => 'uno@example.mx', 'sign_timestamp' => '2021-06-09 20:53:28'],
        ['sign_id' => 3, 'sign_name' => 'LIC. TRES', 'sign_job' => 'Organizadora', 'sign_email' => '', 'sign_timestamp' => '2021-06-09 20:58:12'],
    ]);
    $L->table('events_signatures')->insert([
        ['sign_id' => 1, 'event_id' => 1, 'priority' => 0],
        ['sign_id' => 3, 'event_id' => 1, 'priority' => 2],
        ['sign_id' => 99, 'event_id' => 1, 'priority' => 0],   // firmante inexistente
        ['sign_id' => 1, 'event_id' => 77, 'priority' => 0],   // evento inexistente
    ]);
    $L->table('certificates')->insert([
        ['certificate_id' => 1060, 'event_id' => 1, 'certificate_username' => 'SÁNCHEZ LARA MARÍA', 'certificate_email' => '  ceci@example.mx ', 'certificate_text' => '', 'certificate_notification' => 0, 'certificate_uuid' => '168154514078040266', 'certificate_timestamp' => '2021-06-15 12:02:13'],
        ['certificate_id' => 1061, 'event_id' => 1, 'certificate_username' => 'VARGAS AIDA', 'certificate_email' => 'no-es-correo', 'certificate_text' => 'Texto propio', 'certificate_notification' => 3, 'certificate_uuid' => '168154514078040267', 'certificate_timestamp' => '2021-06-15 12:02:13'],
        ['certificate_id' => 1062, 'event_id' => 2, 'certificate_username' => 'SIN CORREO', 'certificate_email' => '', 'certificate_text' => '', 'certificate_notification' => 1, 'certificate_uuid' => '17015451407804027', 'certificate_timestamp' => '2021-06-16 08:00:00'],
        ['certificate_id' => 1063, 'event_id' => 500, 'certificate_username' => 'HUERFANA UNO', 'certificate_email' => 'h1@example.mx', 'certificate_text' => '', 'certificate_notification' => 1, 'certificate_uuid' => '168154514078040999', 'certificate_timestamp' => '2019-03-01 10:00:00'],
        ['certificate_id' => 1064, 'event_id' => 0, 'certificate_username' => 'HUERFANA DOS', 'certificate_email' => 'h2@example.mx', 'certificate_text' => '', 'certificate_notification' => 0, 'certificate_uuid' => '168154514078041000', 'certificate_timestamp' => '2019-04-01 10:00:00'],
    ]);
});

function runImport(bool $dry = false): array
{
    return app(LegacyImporter::class)->run($dry);
}

it('imports every table with matching counts', function () {
    $r = runImport();

    expect(User::count())->toBe(4)
        ->and(Event::where('legacy_id', '>', 0)->count())->toBe(2)
        ->and(Signer::count())->toBe(2)
        ->and(Certificate::count())->toBe(5)
        ->and($r['counts'])->toMatchArray(['users' => 4, 'events' => 2, 'signers' => 2, 'certificates' => 5, 'event_signer' => 2, 'deliveries' => 3])
        ->and($r['mismatches'])->toBe([]);
});

it('preserves folios verbatim as strings', function () {
    runImport();

    expect(Certificate::where('legacy_id', 1060)->value('folio'))->toBe('168154514078040266')
        ->and(Certificate::where('legacy_id', 1062)->value('folio'))->toBe('17015451407804027');
});

it('never stores the raw md5: it wraps it in bcrypt and flags the account', function () {
    runImport();

    $user = User::where('legacy_id', 8)->first();

    expect($user->password)->not->toBe(md5('usuaria8'))
        ->and($user->password)->toStartWith('$2y$')
        ->and(Hash::check(md5('usuaria8'), $user->password))->toBeTrue()
        ->and($user->legacy_md5)->toBeTrue()
        ->and(DB::table('users')->where('password', md5('usuaria8'))->exists())->toBeFalse();
});

it('lets an imported account log in with its old password and converts it', function () {
    runImport();

    expect(Illuminate\Support\Facades\Auth::attempt(['email' => 'ocho@example.mx', 'password' => 'usuaria8']))->toBeTrue()
        ->and(User::where('legacy_id', 8)->first()->legacy_md5)->toBeFalse();
});

it('does not import a non-md5 password as a usable hash', function () {
    $r = runImport();

    $stored = User::where('legacy_id', 9)->value('password');

    expect($stored)->not->toBe('abc12345')
        ->and(Hash::check('abc12345', $stored))->toBeFalse()
        ->and(User::where('legacy_id', 9)->value('legacy_md5'))->toBeFalsy()
        ->and($r['warnings'])->toContain('1 cuenta(s) con contraseña que no es MD5: requieren restablecer contraseña.');
});

it('maps roles, status and lowercases and trims emails', function () {
    runImport();

    $admin = User::where('legacy_id', 1)->first();
    expect($admin->role)->toBe(Role::Admin)
        ->and($admin->email)->toBe('admin@example.mx')
        ->and($admin->is_active)->toBeTrue()
        ->and(User::where('legacy_id', 10)->first()->is_active)->toBeFalse()
        ->and(User::where('legacy_id', 8)->first()->role)->toBe(Role::User);
});

it('maps event fields and applies defaults', function () {
    runImport();

    $a = Event::where('legacy_id', 1)->first();
    expect($a->name)->toBe('Curso A')
        ->and($a->kind)->toBe(EventKind::Recognition)
        ->and($a->footer_dark)->toBeFalse()
        ->and($a->auto_send)->toBeTrue()
        ->and($a->template->file)->toBe('templates/rosa.png')
        ->and($a->user->legacy_id)->toBe(8);

    $b = Event::where('legacy_id', 2)->first();
    expect($b->kind)->toBe(EventKind::Certificate)
        ->and($b->footer_dark)->toBeTrue()
        ->and($b->template_id)->toBeNull()
        ->and($b->contact_email)->toBeNull()
        ->and($b->auto_send)->toBeFalse();
});

it('assigns events with an unknown owner to the first admin', function () {
    runImport();

    expect(Event::where('legacy_id', 2)->first()->user->legacy_id)->toBe(1);
});

it('puts orphan certificates under a placeholder event owned by the admin', function () {
    $r = runImport();

    $placeholder = Event::where('legacy_id', 0)->first();

    expect($placeholder)->not->toBeNull()
        ->and($placeholder->name)->toBe('Constancias históricas sin evento')
        ->and($placeholder->user->legacy_id)->toBe(1)
        ->and($placeholder->event_date->toDateString())->toBe('2019-03-01')
        ->and($placeholder->certificates()->count())->toBe(2)
        ->and($r['warnings'])->toContain('2 constancia(s) huérfana(s) asignadas al evento "Constancias históricas sin evento".');
});

it('skips pivot rows with a missing side and reports them', function () {
    $r = runImport();

    expect(DB::table('event_signer')->count())->toBe(2)
        ->and(Event::where('legacy_id', 1)->first()->signers()->pluck('sort_order', 'name')->all())
        ->toBe(['DR. UNO' => 0, 'LIC. TRES' => 2])
        ->and($r['warnings'])->toContain('2 fila(s) de events_signatures omitidas (firmante o evento inexistente).');
});

it('trims emails, keeps invalid ones and nulls empty ones', function () {
    runImport();

    expect(Certificate::where('legacy_id', 1060)->value('recipient_email'))->toBe('ceci@example.mx')
        ->and(Certificate::where('legacy_id', 1061)->value('recipient_email'))->toBe('no-es-correo')
        ->and(Certificate::where('legacy_id', 1062)->value('recipient_email'))->toBeNull()
        ->and(Certificate::where('legacy_id', 1060)->value('custom_text'))->toBeNull()
        ->and(Certificate::where('legacy_id', 1061)->value('custom_text'))->toBe('Texto propio');
});

it('imports notified certificates as one sent delivery with the old counter as attempts', function () {
    runImport();

    $d = CertificateDelivery::whereHas('certificate', fn ($q) => $q->where('legacy_id', 1061))->get();

    expect($d)->toHaveCount(1)
        ->and($d[0]->status)->toBe(DeliveryStatus::Sent)
        ->and($d[0]->attempts)->toBe(3)
        ->and($d[0]->sent_at)->toBeNull()
        ->and(CertificateDelivery::whereHas('certificate', fn ($q) => $q->where('legacy_id', 1060))->count())->toBe(0);
});

it('does not duplicate anything on a second run', function () {
    runImport();
    $before = [User::count(), Event::count(), Signer::count(), Certificate::count(), CertificateDelivery::count(), DB::table('event_signer')->count()];

    runImport();

    expect([User::count(), Event::count(), Signer::count(), Certificate::count(), CertificateDelivery::count(), DB::table('event_signer')->count()])->toBe($before);
});

it('keeps a bcrypt password the user already set when importing again', function () {
    runImport();
    $user = User::where('legacy_id', 8)->first();
    $user->update(['password' => 'nueva-clave']);

    runImport();

    expect(Hash::check('nueva-clave', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->legacy_md5)->toBeFalse();
});

it('propagates a password changed in the old system while the account is still unconverted', function () {
    runImport();
    DB::connection('legacy')->table('accounts')->where('account_id', 8)->update(['account_password' => md5('cambiada')]);

    runImport();

    expect(Illuminate\Support\Facades\Auth::attempt(['email' => 'ocho@example.mx', 'password' => 'cambiada']))->toBeTrue();
});

it('updates the attempts counter of an imported delivery on re-run', function () {
    runImport();
    DB::connection('legacy')->table('certificates')->where('certificate_id', 1061)->update(['certificate_notification' => 5]);

    runImport();

    expect(CertificateDelivery::whereHas('certificate', fn ($q) => $q->where('legacy_id', 1061))->value('attempts'))->toBe(5)
        ->and(CertificateDelivery::count())->toBe(3);
});

it('writes nothing on a dry run but still reports counts', function () {
    $r = runImport(dry: true);

    expect(User::count())->toBe(0)
        ->and(Event::count())->toBe(0)
        ->and(Certificate::count())->toBe(0)
        ->and($r['counts']['certificates'])->toBe(5);
});

it('exits the console command with code 0 when counts match', function () {
    $this->artisan('constancias:import-legacy')->assertExitCode(0);
});

it('replaces a raw md5 left in the database by an earlier import with the wrapped form', function () {
    runImport();
    DB::table('users')->where('legacy_id', 8)->update(['password' => md5('usuaria8'), 'legacy_md5' => false]);

    runImport();

    $user = User::where('legacy_id', 8)->first();
    expect($user->password)->toStartWith('$2y$')
        ->and($user->legacy_md5)->toBeTrue()
        ->and(DB::table('users')->where('password', md5('usuaria8'))->exists())->toBeFalse();
});
