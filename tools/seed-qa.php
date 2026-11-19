<?php

use App\Models\ObraSocial;
use App\Models\Usuario;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.database') !== 'gestion_fono_validation') {
    throw new RuntimeException('Solo se permiten datos ficticios en gestion_fono_validation.');
}Usuario::firstOrCreate(['usu_email' => 'qa@example.test'], ['usu_nombre' => 'Verificación local', 'usu_password' => 'VerificacionLocal123!', 'usu_rol' => 'admin', 'usu_activo' => true]);
ObraSocial::firstOrCreate(['os_nombre' => 'Cobertura ficticia QA'], ['os_requiere_recibo' => false, 'os_porcentaje_facturacion' => '100.00']);
echo "Fixtures ficticios preparados exclusivamente en base de validación.\n";
