<?php

namespace App\Console\Commands;

use App\Legacy\LegacyImporter;
use Illuminate\Console\Command;

class ImportLegacy extends Command
{
    protected $signature = 'constancias:import-legacy {--dry-run : Ejecuta la importación completa y la revierte}';

    protected $description = 'Importa el histórico del sistema viejo (tablas legacy_*) al esquema nuevo';

    public function handle(LegacyImporter $importer): int
    {
        $dry = (bool) $this->option('dry-run');

        $this->info($dry ? 'Ensayo (dry-run): no se guardará nada.' : 'Importando histórico…');

        $result = $importer->run($dry);

        $this->table(
            ['Tabla', 'Origen', 'Destino'],
            collect($result['source'])->map(fn ($n, $k) => [$k, $n, $result['counts'][$k]])->values()->all(),
        );

        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }

        if ($result['mismatches'] !== []) {
            foreach ($result['mismatches'] as $m) {
                $this->error("Diferencia: {$m}");
            }

            return self::FAILURE;
        }

        $this->info($dry ? 'Ensayo correcto: los conteos coinciden.' : 'Importación correcta: los conteos coinciden.');

        return self::SUCCESS;
    }
}
