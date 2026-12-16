<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResolucionArancelaria extends Model
{
    protected $table = 'resoluciones_arancelarias';

    protected $primaryKey = 'res_id';

    const CREATED_AT = 'res_created_at';

    const UPDATED_AT = 'res_updated_at';

    protected $guarded = ['res_id'];

    protected function casts(): array
    {
        return ['res_valor_sesion' => 'decimal:2', 'res_vigente_desde' => 'date'];
    }

    public function facturas()
    {
        return $this->hasMany(Factura::class, 'fac_res_id', $this->getKeyName());
    }
}
