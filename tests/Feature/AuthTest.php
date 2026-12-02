<?php

use App\Enums\Role;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function legacyUser(array $attrs = []): User
{
    $user = User::factory()->create($attrs + ['email' => 'legacy@example.mx']);
    // Como lo deja el importador: bcrypt(md5) marcado como heredado.
    DB::table('users')->where('id', $user->id)->update(['password' => Hash::make(md5('secreto')), 'legacy_md5' => true]);

    return $user->fresh();
}

it('logs in a legacy user and converts the wrapped md5 to a bcrypt of the password', function () {
    $user = legacyUser();

    expect(Auth::attempt(['email' => 'legacy@example.mx', 'password' => 'secreto']))->toBeTrue();

    $fresh = $user->fresh();
    expect($fresh->legacy_md5)->toBeFalse()
        ->and(Hash::check('secreto', $fresh->password))->toBeTrue()
        ->and(Hash::check(md5('secreto'), $fresh->password))->toBeFalse();
});

it('rejects a wrong password for a legacy user and leaves the account untouched', function () {
    $user = legacyUser();
    $before = $user->password;

    expect(Auth::attempt(['email' => 'legacy@example.mx', 'password' => 'otra']))->toBeFalse()
        ->and($user->fresh()->password)->toBe($before)
        ->and($user->fresh()->legacy_md5)->toBeTrue();
});

it('does not log in an inactive legacy user with the correct password and leaves the hash unchanged', function () {
    $user = legacyUser(['is_active' => false]);
    $before = $user->password;

    expect(Auth::attempt(['email' => 'legacy@example.mx', 'password' => 'secreto']))->toBeFalse()
        ->and($user->fresh()->password)->toBe($before)
        ->and($user->fresh()->legacy_md5)->toBeTrue();
});

it('does not log in an inactive user with a bcrypt password either', function () {
    User::factory()->create(['email' => 'inactivo@example.mx', 'password' => 'secreto', 'is_active' => false]);

    expect(Auth::attempt(['email' => 'inactivo@example.mx', 'password' => 'secreto']))->toBeFalse();
});

it('never authenticates a raw md5 or plaintext password stored in the database', function () {
    $user = User::factory()->create(['email' => 'raro@example.mx']);
    DB::table('users')->where('id', $user->id)->update(['password' => 'abc12345']);

    expect(Auth::attempt(['email' => 'raro@example.mx', 'password' => 'abc12345']))->toBeFalse();

    DB::table('users')->where('id', $user->id)->update(['password' => md5('secreto'), 'legacy_md5' => false]);

    expect(Auth::attempt(['email' => 'raro@example.mx', 'password' => 'secreto']))->toBeFalse();
});

it('still logs in normal bcrypt users', function () {
    User::factory()->create(['email' => 'ok@example.mx', 'password' => 'secreto']);

    expect(Auth::attempt(['email' => 'ok@example.mx', 'password' => 'secreto']))->toBeTrue();
});

it('logs in through the filament login page with a legacy md5 password', function () {
    legacyUser();

    Livewire::test(Login::class)
        ->fillForm(['email' => 'legacy@example.mx', 'password' => 'secreto'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(Auth::check())->toBeTrue();
});

it('only lets active users into the panel', function () {
    $panel = Filament::getPanel('admin');

    expect(User::factory()->create()->canAccessPanel($panel))->toBeTrue()
        ->and(User::factory()->create(['is_active' => false])->canAccessPanel($panel))->toBeFalse();
});

it('forbids a user from viewing or editing another users event', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $event = Event::factory()->for($owner)->create();

    expect($owner->can('view', $event))->toBeTrue()
        ->and($owner->can('update', $event))->toBeTrue()
        ->and($other->can('view', $event))->toBeFalse()
        ->and($other->can('update', $event))->toBeFalse()
        ->and($other->can('delete', $event))->toBeFalse();
});

it('lets an admin manage every event and certificate', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $event = Event::factory()->create();
    $cert = Certificate::factory()->for($event)->create();

    expect($admin->can('view', $event))->toBeTrue()
        ->and($admin->can('delete', $event))->toBeTrue()
        ->and($admin->can('view', $cert))->toBeTrue();
});

it('scopes certificate permissions through the event owner', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $cert = Certificate::factory()->for(Event::factory()->for($owner))->create();

    expect($owner->can('view', $cert))->toBeTrue()
        ->and($owner->can('update', $cert))->toBeTrue()
        ->and($other->can('view', $cert))->toBeFalse()
        ->and($other->can('update', $cert))->toBeFalse();
});

it('restricts user management to admins', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $user = User::factory()->create();

    expect($admin->can('viewAny', User::class))->toBeTrue()
        ->and($admin->can('create', User::class))->toBeTrue()
        ->and($user->can('viewAny', User::class))->toBeFalse()
        ->and($user->can('create', User::class))->toBeFalse()
        ->and($user->can('update', $admin))->toBeFalse();
});

it('lets any user manage signers but only admins delete them', function () {
    $admin = User::factory()->create(['role' => Role::Admin]);
    $user = User::factory()->create();
    $signer = App\Models\Signer::factory()->create();

    expect($user->can('viewAny', App\Models\Signer::class))->toBeTrue()
        ->and($user->can('update', $signer))->toBeTrue()
        ->and($user->can('delete', $signer))->toBeFalse()
        ->and($admin->can('delete', $signer))->toBeTrue();
});

it('clears the legacy flag whenever the password is changed', function () {
    $user = legacyUser();

    $user->update(['password' => 'otra-clave']);

    expect($user->fresh()->legacy_md5)->toBeFalse()
        ->and(Auth::attempt(['email' => 'legacy@example.mx', 'password' => 'otra-clave']))->toBeTrue();
});
