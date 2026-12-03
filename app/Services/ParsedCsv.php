<?php

namespace App\Services;

/**
 * Resultado del parseo de un CSV de participantes: filas válidas y errores
 * indexados por número de línea (1-based).
 */
class ParsedCsv
{
    /**
     * Filas listas para importar.
     *
     * @var list<array{name: string, email: string, custom_text: ?string}>
     */
    public array $rows = [];

    /**
     * Errores por número de línea (1-based): linea => mensaje.
     *
     * @var array<int, string>
     */
    public array $errors = [];
}
