<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaConversacion extends Model
{
    protected $table = 'ia_conversaciones';

    protected $primaryKey = 'iac_id';

    const CREATED_AT = 'iac_created_at';

    const UPDATED_AT = 'iac_updated_at';

    protected $guarded = ['iac_id'];

    protected function casts(): array
    {
        return [];
    }

    public function usu()
    {
        return $this->belongsTo(Usuario::class, 'iac_usu_id', 'usu_id');
    }

    public function mensajes()
    {
        return $this->hasMany(IaMensaje::class, 'iam_iac_id', $this->getKeyName());
    }
}
