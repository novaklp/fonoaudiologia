<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LiquidacionClinica extends Model
{
    protected $table = 'liquidaciones_clinicas';

    protected $primaryKey = 'liq_id';

    const CREATED_AT = 'liq_created_at';

    const UPDATED_AT = 'liq_updated_at';

    protected $guarded = ['liq_id'];

    protected function casts(): array
    {
        return ['liq_fecha_rendicion' => 'date', 'liq_monto_entregado' => 'decimal:2', 'liq_ioma_incluido' => 'decimal:2', 'liq_particulares_incluido' => 'decimal:2'];
    }

    public function cli()
    {
        return $this->belongsTo(Clinica::class, 'liq_cli_id', 'cli_id');
    }

    public function detalles()
    {
        return $this->hasMany(ComisionDetalle::class, 'com_liq_id', $this->getKeyName());
    }
}
