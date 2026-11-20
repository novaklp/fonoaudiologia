<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('recibos_cobro')->select('rec_cob_id', 'rec_fac_id')->groupBy('rec_cob_id', 'rec_fac_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Hay tareas de recibos duplicadas. Requieren revisión sin borrar su historia.');
        }
        Schema::table('recibos_cobro', function (Blueprint $table) {
            $table->unique(['rec_cob_id', 'rec_fac_id'], 'rec_cobro_factura_unique');
            $table->index(['rec_estado', 'rec_fecha_limite'], 'rec_estado_limite_index');
        });
    }

    public function down(): void
    {
        // InnoDB may remove the original redundant FK index after adding the composite unique.
        if (DB::getDriverName() === 'mysql' && ! Schema::hasIndex('recibos_cobro', 'recibos_cobro_rec_cob_id_foreign')) {
            Schema::table('recibos_cobro', function (Blueprint $table) {
                $table->index('rec_cob_id', 'recibos_cobro_rec_cob_id_foreign');
            });
        }
        Schema::table('recibos_cobro', function (Blueprint $table) {
            $table->dropUnique('rec_cobro_factura_unique');
            $table->dropIndex('rec_estado_limite_index');
        });
    }
};
