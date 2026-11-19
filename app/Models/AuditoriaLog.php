<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditoriaLog extends Model
{
    protected $table = 'auditoria_logs';

    protected $primaryKey = 'aud_id';

    const CREATED_AT = 'aud_created_at';

    const UPDATED_AT = null;

    protected $guarded = ['aud_id'];

    protected function casts(): array
    {
        return ['aud_valores_anteriores' => 'array', 'aud_valores_nuevos' => 'array'];
    }

    public function usu()
    {
        return $this->belongsTo(Usuario::class, 'aud_usu_id', 'usu_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('La auditoría es inmutable.'));
        static::deleting(fn () => throw new \LogicException('La auditoría es inmutable.'));
    }
}
