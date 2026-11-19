<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Paciente extends Model
{
    protected $table = 'pacientes';

    protected $primaryKey = 'pac_id';

    const CREATED_AT = 'pac_created_at';

    const UPDATED_AT = 'pac_updated_at';

    protected $guarded = ['pac_id'];

    protected function casts(): array
    {
        return ['pac_fecha_baja' => 'date'];
    }

    public function cli()
    {
        return $this->belongsTo(Clinica::class, 'pac_cli_id', 'cli_id');
    }

    public function os()
    {
        return $this->belongsTo(ObraSocial::class, 'pac_os_id', 'os_id');
    }

    public function facturas()
    {
        return $this->hasMany(Factura::class, 'fac_pac_id', $this->getKeyName());
    }

    public function autorizaciones()
    {
        return $this->hasMany(Autorizacion::class, 'aut_pac_id', $this->getKeyName());
    }

    public function horarios()
    {
        return $this->hasMany(HorarioPaciente::class, 'hor_pac_id', 'pac_id');
    }

    public function documentos()
    {
        return $this->hasMany(DocumentoPeriodo::class, 'doc_pac_id', $this->getKeyName());
    }
}
