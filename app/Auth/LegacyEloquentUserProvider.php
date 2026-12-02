<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Proveedor Eloquent que además acepta el MD5 heredado del sistema viejo y lo
 * convierte a bcrypt al primer login exitoso. Los usuarios inactivos nunca
 * entran y su hash no se toca.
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

        if ($this->isLegacyMd5($stored)) {
            if (! hash_equals(strtolower($stored), md5($plain))) {
                return false;
            }

            $user->forceFill([$user->getAuthPasswordName() => Hash::make($plain)])->save();

            return true;
        }

        try {
            return parent::validateCredentials($user, $credentials);
        } catch (RuntimeException) {
            // Hash con un algoritmo que no es el configurado (p. ej. texto plano).
            return false;
        }
    }

    private function isLegacyMd5(string $hash): bool
    {
        return (bool) preg_match('/\A[a-f0-9]{32}\z/i', $hash);
    }
}
