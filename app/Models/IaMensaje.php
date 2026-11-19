<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaMensaje extends Model
{
    protected $table = 'ia_mensajes';

    protected $primaryKey = 'iam_id';

    const CREATED_AT = 'iam_created_at';

    const UPDATED_AT = null;

    protected $guarded = ['iam_id'];

    protected function casts(): array
    {
        return [];
    }

    public function iac()
    {
        return $this->belongsTo(IaConversacion::class, 'iam_iac_id', 'iac_id');
    }
}
