<?php

namespace App\Models;

use App\Services\CollectionService;
use App\Services\ExactDecimal;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class CobroBancario extends Model implements HasMedia
{
    use InteractsWithMedia;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('original')->useDisk('documents')->acceptsMimeTypes(array_keys(config('documents.mime_extensions')));
    }

    public function autor()
    {
        return $this->belongsTo(Usuario::class, 'cob_usu_id', 'usu_id');
    }

    public function getImputadoAttribute(): string
    {
        return (string) ($this->imputaciones_sum_imp_monto_asignado ?? $this->imputaciones()->sum('imp_monto_asignado'));
    }

    public function getDisponibleAttribute(): string
    {
        return CollectionService::decimal(ExactDecimal::minor($this->cob_importe_bruto_liquidado) - ExactDecimal::minor($this->imputado));
    }

    protected $table = 'cobros_bancarios';

    protected $primaryKey = 'cob_id';

    const CREATED_AT = 'cob_created_at';

    const UPDATED_AT = 'cob_updated_at';

    protected $guarded = ['cob_id'];

    protected function casts(): array
    {
        return ['cob_contexto' => 'array', 'cob_acreditado_at' => 'datetime', 'cob_fecha_acreditacion' => 'date', 'cob_importe_bruto_liquidado' => 'decimal:2', 'cob_retenciones' => 'decimal:2', 'cob_importe_neto_acreditado' => 'decimal:2'];
    }

    public function os()
    {
        return $this->belongsTo(ObraSocial::class, 'cob_os_id', 'os_id');
    }

    public function imputaciones()
    {
        return $this->hasMany(CobroImputacion::class, 'imp_cob_id', $this->getKeyName());
    }

    public function recibos()
    {
        return $this->hasMany(ReciboCobro::class, 'rec_cob_id', $this->getKeyName());
    }
}
