<?php

return [
    // URL base que se imprime en los QR de las constancias. Debe coincidir con
    // el dominio que responde a /certificate/pdf/{uuid} (hay QR ya impresos).
    'public_base_url' => rtrim(env('CONSTANCIAS_PUBLIC_BASE_URL', env('APP_URL')), '/'),

    // Tamaño máximo del CSV de participantes, en KB.
    'csv_max_kb' => (int) env('CONSTANCIAS_CSV_MAX_KB', 1024),
];
