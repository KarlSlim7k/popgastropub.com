<?php

namespace App\Console\Commands;

use App\Services\FoodbookingMenuImporter;
use Illuminate\Console\Command;

class ImportFoodbookingMenu extends Command
{
    protected $signature = 'menu:import-foodbooking
                            {--path= : Ruta alterna del JSON (por defecto database/data/foodbooking_menu.json)}
                            {--dry-run : Simula la importación sin guardar cambios}';

    protected $description = 'Importa (idempotente) el menú de FoodBooking al sistema interno de pedidos.';

    public function handle(FoodbookingMenuImporter $importer): int
    {
        $stats = $importer->import($this->option('path') ?: null, (bool) $this->option('dry-run'));

        foreach ($stats as $k => $v) {
            $this->line(str_replace('_', ' ', $k) . ": {$v}");
        }
        $this->info($this->option('dry-run') ? 'Simulación completada (sin cambios).' : 'Importación completada.');

        return self::SUCCESS;
    }
}
