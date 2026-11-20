<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cobros_bancarios', function (Blueprint $t) {
            $t->uuid('cob_carga_id')->nullable()->unique();
            $t->foreignId('cob_usu_id')->nullable()->constrained('usuarios', 'usu_id')->restrictOnDelete();
            $t->timestamp('cob_acreditado_at')->nullable();
            $t->json('cob_contexto')->nullable();
        });
        Schema::table('cobro_imputaciones', function (Blueprint $t) {
            $t->uuid('imp_carga_id')->nullable()->index();
            $t->foreignId('imp_usu_id')->nullable()->constrained('usuarios', 'usu_id')->restrictOnDelete();
            $t->json('imp_contexto')->nullable();
            $t->unique(['imp_carga_id', 'imp_fac_id'], 'imputacion_solicitud_factura_unique');
        });
        DB::table('configuraciones')->insert(['cfg_clave' => 'cobros_mutex', 'cfg_valor' => '1', 'cfg_grupo' => 'sistema', 'cfg_descripcion' => 'Bloqueo interno del registro e imputación de cobros.', 'cfg_updated_at' => now()]);
    }

    public function down(): void
    {
        if (DB::table('cobros_bancarios')->whereNotNull('cob_carga_id')->exists() || DB::table('cobro_imputaciones')->whereNotNull('imp_carga_id')->exists()) {
            throw new RuntimeException('Existen cobros auditados. No retirar sus metadatos.');
        }
        Schema::table('cobro_imputaciones', function (Blueprint $t) {
            $t->dropUnique('imputacion_solicitud_factura_unique');
            $t->dropIndex(['imp_carga_id']);
            $t->dropForeign(['imp_usu_id']);
            $t->dropColumn(['imp_carga_id', 'imp_usu_id', 'imp_contexto']);
        });
        Schema::table('cobros_bancarios', function (Blueprint $t) {
            $t->dropUnique(['cob_carga_id']);
            $t->dropForeign(['cob_usu_id']);
            $t->dropColumn(['cob_carga_id', 'cob_usu_id', 'cob_acreditado_at', 'cob_contexto']);
        });
        DB::table('configuraciones')->where('cfg_clave', 'cobros_mutex')->delete();
    }
};
