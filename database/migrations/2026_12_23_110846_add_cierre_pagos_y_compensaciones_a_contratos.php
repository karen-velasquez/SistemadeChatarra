<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cierre de pagos de un contrato con proveedor (después de cerrar envíos) y compensación
// de saldos entre contratos del mismo proveedor: lo pagado de más en uno se usa para
// pagar de menos en otro, sin mover dinero de ningún banco.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contratos', function (Blueprint $table) {
            $table->boolean('pagos_cerrados')->default(false)->after('envios_cerrados_at');
            $table->timestamp('pagos_cerrados_at')->nullable()->after('pagos_cerrados');
        });

        Schema::create('compensaciones_contrato', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('contrato_origen_id')->constrained('contratos');  // tenía saldo a favor
            $table->foreignId('contrato_destino_id')->constrained('contratos'); // tenía saldo en contra
            $table->decimal('monto', 15, 2);                                     // en la moneda de ambos contratos
            $table->date('fecha');
            $table->string('observaciones', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compensaciones_contrato');
        Schema::table('contratos', function (Blueprint $table) {
            $table->dropColumn(['pagos_cerrados', 'pagos_cerrados_at']);
        });
    }
};
