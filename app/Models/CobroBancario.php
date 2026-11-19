<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CobroBancario extends Model
{
    protected $table = 'cobros_bancarios';

    protected $primaryKey = 'cob_id';

    const CREATED_AT = 'cob_created_at';

    const UPDATED_AT = 'cob_updated_at';

    protected $guarded = ['cob_id'];

    protected function casts(): array
    {
        return ['cob_fecha_acreditacion' => 'date', 'cob_importe_bruto_liquidado' => 'decimal:2', 'cob_retenciones' => 'decimal:2', 'cob_importe_neto_acreditado' => 'decimal:2'];
    }

    public function os()
    {
        return $this->belongsTo(ObraSocial::class, 'cob_os_id', 'os_id');
    }

    public function imputaciones()
    {
        return $this->hasMany(CobroImputacion::class, 'imp_cob_id', $this->getKeyName());
    }

    public function recibos()
    {
        return $this->hasMany(ReciboCobro::class, 'rec_cob_id', $this->getKeyName());
    }
}
