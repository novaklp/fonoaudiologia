<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('obras_sociales', function (Blueprint $table) {
            $table->enum('os_presentacion_canal', ['portal', 'email', 'whatsapp', 'otro'])->nullable()->change();
            $table->string('os_presentacion_destino_otro')->nullable()->after('os_presentacion_canal');
            $table->boolean('os_req_planilla')->default(true)->after('os_reglas_facturacion');
            $table->boolean('os_req_autorizacion')->default(false)->after('os_req_planilla');
            $table->boolean('os_req_informe')->default(false)->after('os_req_autorizacion');
            $table->unsignedSmallInteger('os_req_informe_meses')->nullable()->after('os_req_informe');
        });

        Schema::table('presentaciones', function (Blueprint $table) {
            $table->enum('pre_canal', ['portal', 'email', 'whatsapp', 'otro'])->change();
        });
    }

    public function down(): void
    {
        Schema::table('presentaciones', function (Blueprint $table) {
            $table->enum('pre_canal', ['portal', 'email'])->change();
        });

        Schema::table('obras_sociales', function (Blueprint $table) {
            $table->dropColumn([
                'os_presentacion_destino_otro',
                'os_req_planilla',
                'os_req_autorizacion',
                'os_req_informe',
                'os_req_informe_meses',
            ]);
            $table->enum('os_presentacion_canal', ['portal', 'email'])->nullable()->change();
        });
    }
};
