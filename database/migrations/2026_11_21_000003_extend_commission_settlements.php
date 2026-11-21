<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('liquidaciones_clinicas', function (Blueprint $table) {
            $table->uuid('liq_carga_id')->nullable()->unique();
            $table->foreignId('liq_usu_id')->nullable()->constrained('usuarios', 'usu_id')->restrictOnDelete();
            $table->json('liq_contexto')->nullable();
        });
        Schema::table('comisiones_detalle', function (Blueprint $table) {
            $table->foreignId('com_imp_id')->nullable()->constrained('cobro_imputaciones', 'imp_id')->restrictOnDelete();
            $table->decimal('com_base_neta', 12, 2)->nullable();
            $table->decimal('com_porcentaje', 5, 2)->nullable();
            $table->json('com_contexto')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('liquidaciones_clinicas')->whereNotNull('liq_carga_id')->orWhereNotNull('liq_usu_id')->orWhereNotNull('liq_contexto')->exists()
            || DB::table('comisiones_detalle')->whereNotNull('com_contexto')->orWhereNotNull('com_base_neta')->orWhereNotNull('com_imp_id')->orWhereNotNull('com_porcentaje')->exists()) {
            throw new RuntimeException('No se puede quitar el contexto de rendiciones registradas. Conservá la historia.');
        }
        Schema::table('comisiones_detalle', function (Blueprint $table) {
            $table->dropForeign(['com_imp_id']);
            $table->dropColumn(['com_imp_id', 'com_base_neta', 'com_porcentaje', 'com_contexto']);
        });
        Schema::table('liquidaciones_clinicas', function (Blueprint $table) {
            $table->dropForeign(['liq_usu_id']);
            $table->dropUnique(['liq_carga_id']);
            $table->dropColumn(['liq_carga_id', 'liq_usu_id', 'liq_contexto']);
        });
    }
};
