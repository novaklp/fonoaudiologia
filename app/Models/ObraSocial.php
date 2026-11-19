<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ObraSocial extends Model
{
    protected $table = 'obras_sociales';

    protected $primaryKey = 'os_id';

    const CREATED_AT = 'os_created_at';

    const UPDATED_AT = 'os_updated_at';

    protected $guarded = ['os_id'];

    protected function casts(): array
    {
        return ['os_requiere_recibo' => 'boolean', 'os_porcentaje_facturacion' => 'decimal:2', 'os_retencion_estimada_pct' => 'decimal:2'];
    }

    public function pacientes()
    {
        return $this->hasMany(Paciente::class, 'pac_os_id', $this->getKeyName());
    }

    public function facturas()
    {
        return $this->hasMany(Factura::class, 'fac_os_id', $this->getKeyName());
    }
}
