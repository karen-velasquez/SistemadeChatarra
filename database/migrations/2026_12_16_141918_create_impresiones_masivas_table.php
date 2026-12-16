<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impresiones_masivas', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('user_id');
            $table->date('desde');
            $table->date('hasta');
            $table->json('tipos');
            $table->string('estado')->default('pendiente'); // pendiente, procesando, listo, error, sin_documentos
            $table->string('ruta_archivo')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impresiones_masivas');
    }
};
