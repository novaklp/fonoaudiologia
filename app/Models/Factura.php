<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Factura extends Model
{
    protected $table = 'facturas';

    protected $primaryKey = 'fac_id';

    const CREATED_AT = 'fac_created_at';

    const UPDATED_AT = 'fac_updated_at';

    protected $guarded = ['fac_id'];

    protected function casts(): array
    {
        return ['fac_cae_vencimiento' => 'date', 'fac_fecha_emision' => 'date', 'fac_valor_unitario' => 'decimal:2', 'fac_importe_bruto' => 'decimal:2', 'fac_porcentaje_aplicado' => 'decimal:2', 'fac_es_institucional' => 'boolean'];
    }

    public function pac()
    {
        return $this->belongsTo(Paciente::class, 'fac_pac_id', 'pac_id');
    }

    public function cli()
    {
        return $this->belongsTo(Clinica::class, 'fac_cli_id', 'cli_id');
    }

    public function os()
    {
        return $this->belongsTo(ObraSocial::class, 'fac_os_id', 'os_id');
    }

    public function res()
    {
        return $this->belongsTo(ResolucionArancelaria::class, 'fac_res_id', 'res_id');
    }

    public function reemplazada_por()
    {
        return $this->belongsTo(Factura::class, 'fac_reemplazada_por_id', 'fac_id');
    }

    public function presentaciones()
    {
        return $this->hasMany(Presentacion::class, 'pre_fac_id', $this->getKeyName());
    }

    public function imputaciones()
    {
        return $this->hasMany(CobroImputacion::class, 'imp_fac_id', $this->getKeyName());
    }

    public function recibos()
    {
        return $this->hasMany(ReciboCobro::class, 'rec_fac_id', $this->getKeyName());
    }
}
