<?php

namespace App\Filament\Pages\Auth;

use Filament\Actions\Action;
use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Inicio de sesión personalizado: layout de dos columnas con hero en colores
 * pastel (referencia al login de /sup) y textos en español.
 */
class Login extends BaseLogin
{
    protected static string $layout = 'components.layout.login';

    protected string $view = 'filament.pages.auth.login';

    public function getHeading(): string|Htmlable|null
    {
        return 'Bienvenido';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Inicia sesión con tu correo y contraseña.';
    }

    protected function getAuthenticateFormAction(): Action
    {
        return parent::getAuthenticateFormAction()->label('Ingresar');
    }
}
