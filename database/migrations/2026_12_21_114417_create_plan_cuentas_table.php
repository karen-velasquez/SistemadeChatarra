<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Plan Único de Cuentas Tributario (PUCT) del SIN, importado desde database/data/PUCT.xlsx.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_cuentas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();          // ej. 1.1.1.002
            $table->string('nombre');
            $table->unsignedTinyInteger('nivel');            // 1 clase, 2 grupo, 3 subgrupo, 4 cuenta principal, 5 analítica
            $table->string('padre', 30)->nullable()->index(); // código de la cuenta superior
            $table->boolean('aplica_comercial')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_cuentas');
    }
};
