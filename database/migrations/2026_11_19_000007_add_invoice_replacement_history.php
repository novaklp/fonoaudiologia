<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facturas', function (Blueprint $t) {
            $t->text('fac_reemplazo_motivo')->nullable();
            $t->timestamp('fac_reemplazo_at')->nullable();
            $t->foreignId('fac_reemplazo_usu_id')->nullable()->constrained('usuarios', 'usu_id')->restrictOnDelete();
        });
        DB::table('configuraciones')->insert(['cfg_clave' => 'facturas_reemplazo_mutex', 'cfg_valor' => '1', 'cfg_grupo' => 'sistema', 'cfg_descripcion' => 'Bloqueo interno de vínculos entre comprobantes; no es una preferencia.', 'cfg_updated_at' => now()]);
    }

    public function down(): void
    {
        if (DB::table('facturas')->whereNotNull('fac_reemplazo_at')->exists()) {
            throw new RuntimeException('Existen reemplazos auditados. Respaldar y revisar antes de retirar sus metadatos.');
        }
        Schema::table('facturas', function (Blueprint $t) {
            $t->dropForeign(['fac_reemplazo_usu_id']);
            $t->dropColumn(['fac_reemplazo_motivo', 'fac_reemplazo_at', 'fac_reemplazo_usu_id']);
        });
        DB::table('configuraciones')->where('cfg_clave', 'facturas_reemplazo_mutex')->delete();
    }
};
