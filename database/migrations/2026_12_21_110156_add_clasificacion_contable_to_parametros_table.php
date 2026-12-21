<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametros', function (Blueprint $table) {
            // Solo para categorías de gasto/movimiento: costo, gasto, impuesto o no_resultado.
            $table->string('clasificacion_contable', 20)->nullable()->after('valor');
        });
    }

    public function down(): void
    {
        Schema::table('parametros', function (Blueprint $table) {
            $table->dropColumn('clasificacion_contable');
        });
    }
};
