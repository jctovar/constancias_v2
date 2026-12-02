<?php

namespace App\Enums;

/** Valores iguales a `event_options` del sistema viejo. */
enum EventKind: int
{
    case Certificate = 1;
    case Recognition = 2;
    case Degree = 3;

    public function label(): string
    {
        return match ($this) {
            self::Certificate => 'Constancia',
            self::Recognition => 'Reconocimiento',
            self::Degree => 'Titulación',
        };
    }

    /** Encabezado impreso en el PDF. */
    public function pdfLabel(): string
    {
        return match ($this) {
            self::Certificate => 'Otorga la presente constancia',
            self::Recognition => 'Otorga el presente reconocimiento',
            self::Degree => 'Registro de Opción de Titulación',
        };
    }
}
