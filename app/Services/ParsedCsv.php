<?php

namespace App\Services;

class ParsedCsv
{
    /**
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
