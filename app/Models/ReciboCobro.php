<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReciboCobro extends Model
{
    protected $table = 'recibos_cobro';

    protected $primaryKey = 'rec_id';

    const CREATED_AT = 'rec_created_at';

    const UPDATED_AT = 'rec_updated_at';

    protected $guarded = ['rec_id'];

    protected function casts(): array
    {
        return ['rec_fecha_solicitud' => 'datetime', 'rec_fecha_limite' => 'datetime', 'rec_fecha_envio' => 'datetime'];
    }

    public function fac()
    {
        return $this->belongsTo(Factura::class, 'rec_fac_id', 'fac_id');
    }

    public function cob()
    {
        return $this->belongsTo(CobroBancario::class, 'rec_cob_id', 'cob_id');
    }
}
