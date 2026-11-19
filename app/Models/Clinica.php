<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Clinica extends Model
{
    protected $table = 'clinicas';

    protected $primaryKey = 'cli_id';

    const CREATED_AT = 'cli_created_at';

    const UPDATED_AT = 'cli_updated_at';

    protected $guarded = ['cli_id'];

    protected function casts(): array
    {
        return ['cli_porcentaje_comision' => 'decimal:2', 'cli_es_propio' => 'boolean'];
    }

    public function pacientes()
    {
        return $this->hasMany(Paciente::class, 'pac_cli_id', $this->getKeyName());
    }

    public function facturas()
    {
        return $this->hasMany(Factura::class, 'fac_cli_id', $this->getKeyName());
    }
}
