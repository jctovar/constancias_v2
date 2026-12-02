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
    // Inserta el MD5 sin pasar por el cast `hashed`.
    DB::table('users')->where('id', $user->id)->update(['password' => md5($attrs['_plain'] ?? 'secreto')]);

    return $user->fresh();
}

it('logs in a legacy md5 user and rehashes to bcrypt', function () {
    $user = legacyUser();

    expect(Auth::attempt(['email' => 'legacy@example.mx', 'password' => 'secreto']))->toBeTrue();

    $hash = $user->fresh()->password;
    expect($hash)->toStartWith('$2y$')->and(Hash::check('secreto', $hash))->toBeTrue();
});

it('rejects a wrong password for a legacy md5 user and keeps the md5', function () {
    $user = legacyUser();

    expect(Auth::attempt(['email' => 'legacy@example.mx', 'password' => 'otra']))->toBeFalse()
        ->and($user->fresh()->password)->toBe(md5('secreto'));
});

it('does not log in an inactive user with the correct md5 and leaves the hash unchanged', function () {
    $user = legacyUser(['is_active' => false]);

    expect(Auth::attempt(['email' => 'legacy@example.mx', 'password' => 'secreto']))->toBeFalse()
        ->and($user->fresh()->password)->toBe(md5('secreto'));
});

it('does not log in an inactive user with a bcrypt password either', function () {
    User::factory()->create(['email' => 'inactivo@example.mx', 'password' => 'secreto', 'is_active' => false]);

    expect(Auth::attempt(['email' => 'inactivo@example.mx', 'password' => 'secreto']))->toBeFalse();
});

it('never authenticates an account whose stored password is neither bcrypt nor md5', function () {
    $user = User::factory()->create(['email' => 'raro@example.mx']);
    DB::table('users')->where('id', $user->id)->update(['password' => 'abc12345']);

    expect(Auth::attempt(['email' => 'raro@example.mx', 'password' => 'abc12345']))->toBeFalse();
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
