<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presentaciones', function (Blueprint $table) {
            $table->enum('pre_estado_portal', ['en_auditoria', 'observada', 'aprobada', 'enviada', 'recibida'])->change();
        });
        Schema::table('documentos_periodo', function (Blueprint $table) {
            $table->enum('doc_tipo', ['factura', 'asistencia', 'autorizacion', 'otro', 'informe'])->change();
        });
    }

    public function down(): void
    {
        if (DB::table('presentaciones')->whereIn('pre_estado_portal', ['enviada', 'recibida'])->exists()
            || DB::table('documentos_periodo')->where('doc_tipo', 'informe')->exists()) {
            throw new RuntimeException('No se puede revertir: existen envíos, recepciones o informes que deben conservarse.');
        }
        Schema::table('documentos_periodo', function (Blueprint $table) {
            $table->enum('doc_tipo', ['factura', 'asistencia', 'autorizacion', 'otro'])->change();
        });
        Schema::table('presentaciones', function (Blueprint $table) {
            $table->enum('pre_estado_portal', ['en_auditoria', 'observada', 'aprobada'])->change();
        });
    }
};
