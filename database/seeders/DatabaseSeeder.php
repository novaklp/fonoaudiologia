<?php

namespace Database\Seeders;

use App\Models\Clinica;
use App\Models\Configuracion;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([['Senderos', '25.00', false], ['CITBE', '30.00', false], ['Meraki', '25.00', false], ['Consultorio Propio', '0.00', true], ['ETP Institucional', '0.00', false]] as [$name,$pct,$own]) {
            Clinica::firstOrCreate(['cli_nombre' => $name], ['cli_porcentaje_comision' => $pct, 'cli_es_propio' => $own]);
        }foreach (['razon_social' => 'María Florencia Guzmán', 'matricula' => '6835', 'respaldo_destino' => 'local'] as $key => $value) {
            Configuracion::firstOrCreate(['cfg_clave' => $key], ['cfg_valor' => $value, 'cfg_grupo' => config('settings.'.$key)[1], 'cfg_descripcion' => config('settings.'.$key)[0]]);
        }
    }
}
