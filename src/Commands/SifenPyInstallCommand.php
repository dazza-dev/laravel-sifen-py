<?php

namespace DazzaDev\LaravelSifenPy\Commands;

use DazzaDev\LaravelSifenPy\Models\SifenListing;
use DazzaDev\SifenPy\Listing;
use Illuminate\Console\Command;

class SifenPyInstallCommand extends Command
{
    protected $signature = 'sifen-py:install';

    protected $description = 'Llena la tabla sifen_listings con los catálogos del SIFEN';

    /**
     * Insert every catalog of the generator, skipping codes already stored.
     */
    public function handle(): int
    {
        $this->info('Iniciando instalación de SIFEN PY ...');

        foreach (Listing::catalogs() as $type) {
            $rows = array_map(fn (array $item) => [
                'name' => $item['name'],
                'code' => (string) $item['code'],
                'data' => ($extra = array_diff_key($item, ['code' => 0, 'name' => 0])) ? json_encode($extra) : null,
                'type' => $type,
                'created_at' => now(),
                'updated_at' => now(),
            ], Listing::get($type));

            foreach (array_chunk($rows, 500) as $chunk) {
                SifenListing::query()->insertOrIgnore($chunk);
            }

            $this->info("Datos de {$type} insertados correctamente.");
        }

        $this->info('Proceso finalizado con éxito.');

        return self::SUCCESS;
    }
}
