<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('obras_sociales', function (Blueprint $table) {
            $table->enum('os_recibo_canal', ['portal', 'email'])->nullable();
            $table->string('os_recibo_destino')->nullable();
            $table->text('os_recibo_instrucciones')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('obras_sociales', function (Blueprint $table) {
            $table->dropColumn(['os_recibo_canal', 'os_recibo_destino', 'os_recibo_instrucciones']);
        });
    }
};
