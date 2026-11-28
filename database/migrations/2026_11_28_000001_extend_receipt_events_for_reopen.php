<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recibos_eventos', function (Blueprint $table) {
            $table->enum('rce_estado', ['enviado', 'confirmado', 'reabierto'])->change();
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS rce_no_update BEFORE UPDATE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS rce_no_delete BEFORE DELETE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
        }
    }

    public function down(): void
    {
        if (DB::table('recibos_eventos')->where('rce_estado', 'reabierto')->exists()) {
            throw new RuntimeException('Existen reaperturas de recibos registradas. Conservá el historial.');
        }
        Schema::table('recibos_eventos', function (Blueprint $table) {
            $table->enum('rce_estado', ['enviado', 'confirmado'])->change();
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS rce_no_update BEFORE UPDATE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS rce_no_delete BEFORE DELETE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
        }
    }
};
