<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Capital, aportes, reservas, resultados acumulados... de cada empresa: el sistema no
// los genera solo, se registran a mano y alimentan la clase 3 del Balance General.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registros_patrimonio', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->string('cuenta_codigo', 30)->index(); // código del PUCT, clase 3
            $table->date('fecha');
            $table->decimal('monto', 15, 2);               // en Bs; negativo para retiros o reducciones
            $table->string('concepto');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registros_patrimonio');
    }
};
