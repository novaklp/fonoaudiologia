<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HorarioPaciente extends Model
{
    protected $table = 'horarios_paciente';

    protected $primaryKey = 'hor_id';

    const CREATED_AT = 'hor_created_at';

    const UPDATED_AT = 'hor_updated_at';

    protected $guarded = ['hor_id'];

    protected function casts(): array
    {
        return ['hor_desde' => 'date', 'hor_hasta' => 'date', 'hor_dia' => 'integer', 'hor_duracion' => 'integer'];
    }

    public function pac()
    {
        return $this->belongsTo(Paciente::class, 'hor_pac_id', 'pac_id');
    }

    public function cli()
    {
        return $this->belongsTo(Clinica::class, 'hor_cli_id', 'cli_id');
    }

    public function aut()
    {
        return $this->belongsTo(Autorizacion::class, 'hor_aut_id', 'aut_id');
    }

    public function eventos()
    {
        return $this->hasMany(AgendaEvento::class, 'age_hor_id', 'hor_id');
    }
}
