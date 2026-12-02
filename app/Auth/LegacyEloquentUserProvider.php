<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Proveedor Eloquent que además acepta las cuentas heredadas (bcrypt envolviendo
 * el MD5 del sistema viejo) y las convierte a bcrypt de la contraseña al primer
 * login exitoso. Los usuarios inactivos nunca entran y su hash no se toca.
 */
class LegacyEloquentUserProvider extends EloquentUserProvider
{
    public function validateCredentials(UserContract $user, #[\SensitiveParameter] array $credentials): bool
    {
        $plain = $credentials['password'] ?? null;
        $stored = $user->getAuthPassword();

        if (! is_string($plain) || $plain === '' || ! is_string($stored) || $stored === '') {
            return false;
        }

        if (isset($user->is_active) && ! $user->is_active) {
            return false;
        }

        // Cuentas importadas: `password` = bcrypt(md5 heredado). El MD5 crudo nunca se guarda.
        if ($user->legacy_md5 ?? false) {
            if (! $this->safeCheck(md5($plain), $stored)) {
                return false;
            }

            $user->forceFill([
                $user->getAuthPasswordName() => Hash::make($plain),
                'legacy_md5' => false,
            ])->save();

            return true;
        }

        try {
            return parent::validateCredentials($user, $credentials);
        } catch (RuntimeException) {
            // Hash que no es bcrypt (p. ej. un MD5 crudo o texto plano): nunca autentica.
            return false;
        }
    }

    private function safeCheck(string $plain, string $hash): bool
    {
        try {
            return Hash::check($plain, $hash);
        } catch (RuntimeException) {
            return false;
        }
    }
}
