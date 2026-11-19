<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentoPeriodo extends Model
{
    protected $table = 'documentos_periodo';

    protected $primaryKey = 'doc_id';

    const CREATED_AT = 'doc_created_at';

    const UPDATED_AT = 'doc_updated_at';

    protected $guarded = ['doc_id'];

    protected function casts(): array
    {
        return [];
    }

    public function pac()
    {
        return $this->belongsTo(Paciente::class, 'doc_pac_id', 'pac_id');
    }

    public function aut()
    {
        return $this->belongsTo(Autorizacion::class, 'doc_aut_id', 'aut_id');
    }

    public function usu()
    {
        return $this->belongsTo(Usuario::class, 'doc_usu_id', 'usu_id');
    }
}
