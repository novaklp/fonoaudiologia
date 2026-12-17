<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agenda_eventos', function (Blueprint $t) {
            $t->engine = 'InnoDB';
            $t->bigIncrements('age_id');
            $t->date('age_fecha');
            $t->unsignedBigInteger('age_hor_id')->nullable();
            $t->unsignedBigInteger('age_pac_id')->nullable();
            $t->unsignedBigInteger('age_cli_id')->nullable();
            $t->enum('age_tipo', ['asistencia_confirmada', 'no_asiste', 'turno_puntual', 'descanso', 'nota']);
            $t->time('age_inicio')->nullable();
            $t->time('age_fin')->nullable();
            $t->unsignedSmallInteger('age_duracion')->nullable();
            $t->text('age_nota')->nullable();
            $t->timestamp('age_created_at')->nullable();
            $t->timestamp('age_updated_at')->nullable();

            $t->foreign('age_hor_id')->references('hor_id')->on('horarios_paciente')->restrictOnDelete();
            $t->foreign('age_pac_id')->references('pac_id')->on('pacientes')->restrictOnDelete();
            $t->foreign('age_cli_id')->references('cli_id')->on('clinicas')->restrictOnDelete();
            $t->index('age_fecha', 'agenda_eventos_fecha_index');
            $t->index(['age_fecha', 'age_hor_id'], 'agenda_eventos_fecha_hor_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_eventos');
    }
};
