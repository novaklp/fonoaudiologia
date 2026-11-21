<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class LiquidacionClinica extends Model implements HasMedia
{
    use InteractsWithMedia;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('original')->useDisk('documents')->acceptsMimeTypes(array_keys(config('documents.mime_extensions')));
    }

    protected $table = 'liquidaciones_clinicas';

    protected $primaryKey = 'liq_id';

    const CREATED_AT = 'liq_created_at';

    const UPDATED_AT = 'liq_updated_at';

    protected $guarded = ['liq_id'];

    protected function casts(): array
    {
        return ['liq_fecha_rendicion' => 'date', 'liq_monto_entregado' => 'decimal:2', 'liq_ioma_incluido' => 'decimal:2', 'liq_particulares_incluido' => 'decimal:2', 'liq_contexto' => 'array'];
    }

    public function cli()
    {
        return $this->belongsTo(Clinica::class, 'liq_cli_id', 'cli_id');
    }

    public function detalles()
    {
        return $this->hasMany(ComisionDetalle::class, 'com_liq_id', $this->getKeyName());
    }

    public function autor()
    {
        return $this->belongsTo(Usuario::class, 'liq_usu_id', 'usu_id');
    }
}
