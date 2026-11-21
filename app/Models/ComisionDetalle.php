<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComisionDetalle extends Model
{
    protected $table = 'comisiones_detalle';

    protected $primaryKey = 'com_id';

    const CREATED_AT = 'com_created_at';

    const UPDATED_AT = null;

    protected $guarded = ['com_id'];

    protected function casts(): array
    {
        return ['com_monto_esperado' => 'decimal:2', 'com_monto_pagado' => 'decimal:2', 'com_base_neta' => 'decimal:2', 'com_porcentaje' => 'decimal:2', 'com_contexto' => 'array'];
    }

    public function liq()
    {
        return $this->belongsTo(LiquidacionClinica::class, 'com_liq_id', 'liq_id');
    }

    public function fac()
    {
        return $this->belongsTo(Factura::class, 'com_fac_id', 'fac_id');
    }

    public function pac()
    {
        return $this->belongsTo(Paciente::class, 'com_pac_id', 'pac_id');
    }

    public function imputacion()
    {
        return $this->belongsTo(CobroImputacion::class, 'com_imp_id', 'imp_id');
    }
}
