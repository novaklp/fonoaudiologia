<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CobroImputacion extends Model
{
    protected $table = 'cobro_imputaciones';

    protected $primaryKey = 'imp_id';

    const CREATED_AT = 'imp_created_at';

    const UPDATED_AT = null;

    protected $guarded = ['imp_id'];

    protected function casts(): array
    {
        return ['imp_contexto' => 'array', 'imp_monto_asignado' => 'decimal:2'];
    }

    public function cob()
    {
        return $this->belongsTo(CobroBancario::class, 'imp_cob_id', 'cob_id');
    }

    public function fac()
    {
        return $this->belongsTo(Factura::class, 'imp_fac_id', 'fac_id');
    }
}
