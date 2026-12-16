<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('impresiones_masivas', function (Blueprint $table) {
            $table->unsignedInteger('total')->nullable()->after('estado');
            $table->unsignedInteger('procesados')->default(0)->after('total');
            $table->timestamp('iniciado_at')->nullable()->after('procesados');
        });
    }

    public function down(): void
    {
        Schema::table('impresiones_masivas', function (Blueprint $table) {
            $table->dropColumn(['total', 'procesados', 'iniciado_at']);
        });
    }
};
