<?php

namespace Database\Seeders;

use App\Models\PlanCuenta;
use Illuminate\Database\Seeder;
use PhpOffice\PhpSpreadsheet\IOFactory;

// Importa el PUCT oficial (database/data/PUCT.xlsx). Columnas del Excel: C | G | SG | CP | CA |
// NOMBRE | COMERCIAL | ... Las analíticas "XXX" son espacios para que cada empresa abra las
// suyas, así que no se importan. Se puede volver a correr: actualiza por código.
class PlanCuentasSeeder extends Seeder
{
    public function run(): void
    {
        $filas = IOFactory::load(database_path('data/PUCT.xlsx'))->getSheet(0)->toArray(null, true, false, false);

        foreach (array_slice($filas, 1) as $f) {
            $partes = array_values(array_filter(
                array_map(fn ($v) => trim((string) $v), array_slice($f, 0, 5)),
                fn ($v) => $v !== ''
            ));
            $nombre = trim((string) ($f[5] ?? ''));

            if (!$partes || $nombre === '' || strtoupper($nombre) === 'XXX') {
                continue;
            }

            PlanCuenta::updateOrCreate(
                ['codigo' => implode('.', $partes)],
                [
                    'nombre'           => $nombre,
                    'nivel'            => count($partes),
                    'padre'            => count($partes) > 1 ? implode('.', array_slice($partes, 0, -1)) : null,
                    'aplica_comercial' => strtoupper(trim((string) ($f[6] ?? ''))) === 'X',
                ]
            );
        }
    }
}
