<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('autorizaciones', function (Blueprint $t) {
            $t->string('aut_numero')->nullable();
            $t->json('aut_datos_cargados')->nullable();
            $t->text('aut_motivo_revision')->nullable();
            $t->unsignedBigInteger('aut_renueva_id')->nullable();
            $t->foreign('aut_renueva_id')->references('aut_id')->on('autorizaciones')->restrictOnDelete();
            $t->index(['aut_pac_id', 'aut_vigente_desde', 'aut_vigente_hasta'], 'aut_paciente_vigencia_index');
        });
    }

    public function down(): void
    {
        Schema::table('autorizaciones', function (Blueprint $t) {
            $t->dropForeign(['aut_renueva_id']);
            $t->dropIndex('aut_paciente_vigencia_index');
            $t->dropColumn(['aut_numero', 'aut_datos_cargados', 'aut_motivo_revision', 'aut_renueva_id']);
        });
    }
};
