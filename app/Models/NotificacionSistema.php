<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificacionSistema extends Model
{
    protected $table = 'notificaciones_sistema';

    protected $primaryKey = 'not_id';

    const CREATED_AT = 'not_created_at';

    const UPDATED_AT = null;

    protected $guarded = ['not_id'];

    protected function casts(): array
    {
        return ['not_leida' => 'boolean'];
    }
}
