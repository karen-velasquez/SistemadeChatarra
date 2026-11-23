<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tramos', function (Blueprint $table) {
            // Boleta que se entrega al llegar el camión al cliente; luego se elige al pagar al proveedor.
            $table->string('numero_boleta', 20)->nullable()->after('documento_entrega')->index();
        });
    }

    public function down(): void
    {
        Schema::table('tramos', function (Blueprint $table) {
            $table->dropIndex(['numero_boleta']);
            $table->dropColumn('numero_boleta');
        });
    }
};
