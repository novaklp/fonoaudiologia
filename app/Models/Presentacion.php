<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Presentacion extends Model
{
    protected $table = 'presentaciones';

    protected $primaryKey = 'pre_id';

    const CREATED_AT = 'pre_created_at';

    const UPDATED_AT = 'pre_updated_at';

    protected $guarded = ['pre_id'];

    protected function casts(): array
    {
        return ['pre_fecha' => 'datetime'];
    }

    public function fac()
    {
        return $this->belongsTo(Factura::class, 'pre_fac_id', 'fac_id');
    }
}
