<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
use App\Models\AuditoriaLog;
use App\Models\CobroImputacion;
use App\Models\ReciboCobro;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (DB::connection()->getDatabaseName() !== 'gestion_fono_validation' || DB::getDriverName() !== 'mysql') {
    throw new RuntimeException('Solo MySQL QA');
}
$before = [ReciboCobro::count(), CobroImputacion::count(), AuditoriaLog::count()];
$migration = require __DIR__.'/../database/migrations/2026_11_20_000004_index_receipt_tasks.php';
$migration->down();
if (Schema::hasIndex('recibos_cobro', 'rec_cobro_factura_unique') || ! Schema::hasIndex('recibos_cobro', 'recibos_cobro_rec_cob_id_foreign') || count(Schema::getForeignKeys('recibos_cobro')) !== 2) {
    throw new RuntimeException('Reversión inconsistente');
}
$migration->up();
if (! Schema::hasIndex('recibos_cobro', 'rec_cobro_factura_unique') || ! Schema::hasIndex('recibos_cobro', 'rec_estado_limite_index') || $before !== [ReciboCobro::count(), CobroImputacion::count(), AuditoriaLog::count()]) {
    throw new RuntimeException('Datos o índices inconsistentes');
}
echo 'Reversión/reaplicación MySQL: índices y dos FK válidos; tareas, imputaciones y auditoría intactos.'.PHP_EOL;
