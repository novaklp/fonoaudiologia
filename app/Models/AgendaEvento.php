<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgendaEvento extends Model
{
    protected $table = 'agenda_eventos';

    protected $primaryKey = 'age_id';

    const CREATED_AT = 'age_created_at';

    const UPDATED_AT = 'age_updated_at';

    protected $guarded = ['age_id'];

    protected function casts(): array
    {
        return [
            'age_fecha' => 'date',
            'age_duracion' => 'integer',
        ];
    }

    public function hor()
    {
        return $this->belongsTo(HorarioPaciente::class, 'age_hor_id', 'hor_id');
    }

    public function pac()
    {
        return $this->belongsTo(Paciente::class, 'age_pac_id', 'pac_id');
    }

    public function cli()
    {
        return $this->belongsTo(Clinica::class, 'age_cli_id', 'cli_id');
    }
}
