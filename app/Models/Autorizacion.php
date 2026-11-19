<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Autorizacion extends Model
{
    protected $table = 'autorizaciones';

    protected $primaryKey = 'aut_id';

    const CREATED_AT = 'aut_created_at';

    const UPDATED_AT = 'aut_updated_at';

    protected $guarded = ['aut_id'];

    protected function casts(): array
    {
        return ['aut_vigente_desde' => 'date', 'aut_vigente_hasta' => 'date', 'aut_datos_cargados' => 'array', 'aut_datos_extraidos' => 'array', 'aut_datos_confirmados' => 'array', 'aut_validada_at' => 'datetime'];
    }

    public function pac()
    {
        return $this->belongsTo(Paciente::class, 'aut_pac_id', 'pac_id');
    }

    public function os()
    {
        return $this->belongsTo(ObraSocial::class, 'aut_os_id', 'os_id');
    }

    public function validada_por()
    {
        return $this->belongsTo(Usuario::class, 'aut_validada_por_id', 'usu_id');
    }

    public function renueva()
    {
        return $this->belongsTo(self::class, 'aut_renueva_id', 'aut_id');
    }

    public function horarios()
    {
        return $this->hasMany(HorarioPaciente::class, 'hor_aut_id', 'aut_id');
    }

    public function renovaciones()
    {
        return $this->hasMany(self::class, 'aut_renueva_id', 'aut_id');
    }
}
