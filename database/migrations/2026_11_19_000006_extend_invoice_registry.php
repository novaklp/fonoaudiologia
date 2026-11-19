<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facturas', function (Blueprint $t) {
            $t->foreignId('fac_aut_id')->nullable()->constrained('autorizaciones', 'aut_id')->restrictOnDelete();
            $t->foreignId('fac_doc_id')->nullable()->constrained('documentos_periodo', 'doc_id')->restrictOnDelete();
            $t->foreignId('fac_nc_de_id')->nullable()->unique()->constrained('facturas', 'fac_id')->restrictOnDelete();
            $t->json('fac_contexto')->nullable();
            $t->text('fac_descripcion')->nullable();
            $t->uuid('fac_carga_id')->nullable()->unique();
            $t->unsignedBigInteger('fac_usu_id')->nullable();
            $t->foreign('fac_usu_id')->references('usu_id')->on('usuarios')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('facturas', function (Blueprint $t) {
            $t->dropForeign(['fac_nc_de_id']);
            $t->dropUnique(['fac_nc_de_id']);
            $t->dropForeign(['fac_aut_id']);
            $t->dropForeign(['fac_doc_id']);
            $t->dropForeign(['fac_usu_id']);
            $t->dropUnique(['fac_carga_id']);
            $t->dropColumn(['fac_nc_de_id', 'fac_aut_id', 'fac_doc_id', 'fac_contexto', 'fac_descripcion', 'fac_carga_id', 'fac_usu_id']);
        });
    }
};
