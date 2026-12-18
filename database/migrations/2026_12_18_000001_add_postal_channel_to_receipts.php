<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('obras_sociales', function (Blueprint $table) {
            $table->enum('os_recibo_canal', ['portal', 'email', 'presencial_postal'])->nullable()->change();
        });
        Schema::table('recibos_eventos', function (Blueprint $table) {
            $table->enum('rce_canal', ['portal', 'email', 'presencial_postal'])->change();
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS rce_no_update BEFORE UPDATE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS rce_no_delete BEFORE DELETE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
        }
    }

    public function down(): void
    {
        if (DB::table('obras_sociales')->where('os_recibo_canal', 'presencial_postal')->exists()
            || DB::table('recibos_eventos')->where('rce_canal', 'presencial_postal')->exists()) {
            throw new RuntimeException('Existen registros con canal presencial_postal. Conservá el historial.');
        }
        Schema::table('obras_sociales', function (Blueprint $table) {
            $table->enum('os_recibo_canal', ['portal', 'email'])->nullable()->change();
        });
        Schema::table('recibos_eventos', function (Blueprint $table) {
            $table->enum('rce_canal', ['portal', 'email'])->change();
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS rce_no_update BEFORE UPDATE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS rce_no_delete BEFORE DELETE ON recibos_eventos BEGIN SELECT RAISE(ABORT, 'Historial de recibo inmutable'); END");
        }
    }
};
