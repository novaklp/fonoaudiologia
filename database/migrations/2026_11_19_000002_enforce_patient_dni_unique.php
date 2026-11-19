<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $invalid = false;
        DB::table('pacientes')->select('pac_id', 'pac_dni')->orderBy('pac_id')->chunkById(500, function ($rows) use (&$invalid) {
            foreach ($rows as $row) {
                if (! preg_match('/^[0-9]+$/D', $row->pac_dni)) {
                    $invalid = true;
                }
            }
        }, 'pac_id');
        if ($invalid || DB::table('pacientes')->select('pac_dni')->groupBy('pac_dni')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('No se puede crear la restricción de DNI: revisar fichas con DNI inválido o duplicado. No se modificaron ni fusionaron registros.');
        }
        Schema::table('pacientes', fn (Blueprint $t) => $t->unique('pac_dni', 'pacientes_pac_dni_unique'));
    }

    public function down(): void
    {
        Schema::table('pacientes', fn (Blueprint $t) => $t->dropUnique('pacientes_pac_dni_unique'));
    }
};
