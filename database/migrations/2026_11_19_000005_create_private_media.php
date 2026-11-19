<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->uuid()->nullable()->unique();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable()->index();
            $table->nullableTimestamps();
        });
        Schema::table('documentos_periodo', function (Blueprint $t) {
            $t->string('doc_periodo')->nullable()->change();
            $t->json('doc_contexto')->nullable();
            $t->text('doc_observaciones')->nullable();
            $t->uuid('doc_carga_id')->nullable()->unique();
            $t->index(['doc_pac_id', 'doc_periodo', 'doc_tipo'], 'documentos_busqueda_index');
        });
    }

    public function down(): void
    {
        if (DB::table('documentos_periodo')->whereNull('doc_periodo')->exists()) {
            throw new RuntimeException('Hay originales de autorización sin período mensual. Respaldar y revisar antes de revertir esta migración.');
        }
        Schema::table('documentos_periodo', function (Blueprint $t) {
            $t->dropIndex('documentos_busqueda_index');
            $t->dropUnique(['doc_carga_id']);
            $t->dropColumn(['doc_contexto', 'doc_observaciones', 'doc_carga_id']);
            $t->string('doc_periodo')->nullable(false)->change();
        });
        Schema::dropIfExists('media');
    }
};
