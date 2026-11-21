<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReciboEvento extends Model
{
    protected $table = 'recibos_eventos';

    protected $primaryKey = 'rce_id';

    const CREATED_AT = 'rce_created_at';

    const UPDATED_AT = null;

    protected $guarded = ['rce_id'];

    protected function casts(): array
    {
        return ['rce_fecha' => 'immutable_datetime'];
    }

    public function recibo()
    {
        return $this->belongsTo(ReciboCobro::class, 'rce_rec_id', 'rec_id');
    }

    public function autor()
    {
        return $this->belongsTo(Usuario::class, 'rce_usu_id', 'usu_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Los eventos de recibo conservan su historia.'));
        static::deleting(fn () => throw new \LogicException('Los eventos de recibo conservan su historia.'));
    }
}
