<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('obras_sociales', function (Blueprint $table) {
            $table->enum('os_presentacion_canal', ['portal', 'email'])->nullable()->after('os_email_facturacion');
        });
    }

    public function down(): void
    {
        Schema::table('obras_sociales', function (Blueprint $table) {
            $table->dropColumn('os_presentacion_canal');
        });
    }
};
