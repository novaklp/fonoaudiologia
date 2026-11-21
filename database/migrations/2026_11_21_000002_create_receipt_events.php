<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recibos_eventos', function (Blueprint $table) {
            $table->bigIncrements('rce_id');
            $table->foreignId('rce_rec_id')->constrained('recibos_cobro', 'rec_id')->restrictOnDelete();
            $table->foreignId('rce_usu_id')->constrained('usuarios', 'usu_id')->restrictOnDelete();
            $table->uuid('rce_carga_id')->unique();
            $table->enum('rce_estado', ['enviado', 'confirmado']);
            $table->dateTime('rce_fecha');
            $table->enum('rce_canal', ['portal', 'email']);
            $table->string('rce_destino');
            $table->text('rce_observaciones')->nullable();
            $table->timestamp('rce_created_at')->nullable();
            $table->index(['rce_rec_id', 'rce_fecha', 'rce_id'], 'recibos_eventos_historia_index');
        });
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER rce_no_update BEFORE UPDATE ON recibos_eventos FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Historial de recibo inmutable'");
            DB::unprepared("CREATE TRIGGER rce_no_delete BEFORE DELETE ON recibos_eventos FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Historial de recibo inmutable'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER rce_no_update BEFORE UPDATE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
            DB::unprepared("CREATE TRIGGER rce_no_delete BEFORE DELETE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
        }
    }

    public function down(): void
    {
        if (DB::table('recibos_eventos')->exists()) {
            throw new RuntimeException('No se pueden eliminar eventos de recibos existentes. Conservá el historial.');
        }
        DB::unprepared('DROP TRIGGER IF EXISTS rce_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS rce_no_delete');
        Schema::dropIfExists('recibos_eventos');
    }
};
