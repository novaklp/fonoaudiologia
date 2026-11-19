<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Configuracion extends Model
{
    protected $table = 'configuraciones';

    protected $primaryKey = 'cfg_id';

    const CREATED_AT = null;

    const UPDATED_AT = 'cfg_updated_at';

    protected $guarded = ['cfg_id'];

    protected function casts(): array
    {
        return [];
    }
}
