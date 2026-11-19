<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('horarios_paciente', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->bigIncrements('hor_id');
            $t->unsignedBigInteger('hor_pac_id');
            $t->unsignedBigInteger('hor_cli_id');
            $t->unsignedBigInteger('hor_aut_id')->nullable();
            $t->unsignedTinyInteger('hor_dia');
            $t->time('hor_inicio');
            $t->time('hor_fin');
            $t->unsignedTinyInteger('hor_duracion');
            $t->date('hor_desde');
            $t->date('hor_hasta');
            $t->enum('hor_estado', ['activo', 'cancelado'])->default('activo');
            $t->text('hor_notas')->nullable();
            $t->text('hor_motivo')->nullable();
            $t->timestamp('hor_created_at')->nullable();
            $t->timestamp('hor_updated_at')->nullable();
            $t->foreign('hor_pac_id')->references('pac_id')->on('pacientes')->restrictOnDelete();
            $t->foreign('hor_cli_id')->references('cli_id')->on('clinicas')->restrictOnDelete();
            $t->foreign('hor_aut_id')->references('aut_id')->on('autorizaciones')->restrictOnDelete();
            $t->index(['hor_estado', 'hor_dia', 'hor_desde', 'hor_hasta'], 'horarios_conflictos_index');
            $t->index(['hor_pac_id', 'hor_desde'], 'horarios_paciente_index');
        });
        DB::table('configuraciones')->insert(['cfg_clave' => 'agenda_mutex', 'cfg_valor' => '1', 'cfg_grupo' => 'sistema', 'cfg_descripcion' => 'Bloqueo interno de escritura de agenda; no es una preferencia de usuario.', 'cfg_updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('horarios_paciente');
        DB::table('configuraciones')->where('cfg_clave', 'agenda_mutex')->delete();
    }
};
