<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $tablas = ['pagos_proveedor', 'pagos_camion', 'pagos_cliente', 'tramos'];

    public function up(): void
    {
        foreach ($this->tablas as $tabla) {
            DB::statement("ALTER TABLE `{$tabla}` MODIFY `numero_boleta` VARCHAR(40) NULL");
        }
    }

    public function down(): void
    {
        foreach ($this->tablas as $tabla) {
            DB::statement("ALTER TABLE `{$tabla}` MODIFY `numero_boleta` VARCHAR(20) NULL");
        }
    }
};
