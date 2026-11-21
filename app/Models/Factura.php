<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Factura extends Model implements HasMedia
{
    use InteractsWithMedia;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('original')->useDisk('documents')->acceptsMimeTypes(array_keys(config('documents.mime_extensions')));
    }

    protected $table = 'facturas';

    protected $primaryKey = 'fac_id';

    const CREATED_AT = 'fac_created_at';

    const UPDATED_AT = 'fac_updated_at';

    protected $guarded = ['fac_id'];

    protected function casts(): array
    {
        return ['fac_reemplazo_at' => 'datetime', 'fac_contexto' => 'array', 'fac_cae_vencimiento' => 'date', 'fac_fecha_emision' => 'date', 'fac_valor_unitario' => 'decimal:2', 'fac_importe_bruto' => 'decimal:2', 'fac_porcentaje_aplicado' => 'decimal:2', 'fac_es_institucional' => 'boolean'];
    }

    public function facturaAnulada()
    {
        return $this->belongsTo(self::class, 'fac_nc_de_id', 'fac_id');
    }

    public function notaCredito()
    {
        return $this->hasOne(self::class, 'fac_nc_de_id', 'fac_id');
    }

    public function autorizacion()
    {
        return $this->belongsTo(Autorizacion::class, 'fac_aut_id', 'aut_id');
    }

    public function documento()
    {
        return $this->belongsTo(DocumentoPeriodo::class, 'fac_doc_id', 'doc_id');
    }

    public function autor()
    {
        return $this->belongsTo(Usuario::class, 'fac_usu_id', 'usu_id');
    }

    public function scopeExigibles($query)
    {
        return $query->where('fac_tipo', 'FC')->whereIn('fac_estado', ['emitida', 'presentada', 'observada', 'aprobada'])->whereNull('fac_reemplazada_por_id');
    }

    public function getIdentificacionAttribute(): string
    {
        return $this->fac_tipo.' '.$this->fac_punto_venta.'-'.$this->fac_numero;
    }

    public function pac()
    {
        return $this->belongsTo(Paciente::class, 'fac_pac_id', 'pac_id');
    }

    public function cli()
    {
        return $this->belongsTo(Clinica::class, 'fac_cli_id', 'cli_id');
    }

    public function os()
    {
        return $this->belongsTo(ObraSocial::class, 'fac_os_id', 'os_id');
    }

    public function res()
    {
        return $this->belongsTo(ResolucionArancelaria::class, 'fac_res_id', 'res_id');
    }

    public function reemplazaA()
    {
        return $this->hasMany(self::class, 'fac_reemplazada_por_id', 'fac_id');
    }

    public function reemplazoAutor()
    {
        return $this->belongsTo(Usuario::class, 'fac_reemplazo_usu_id', 'usu_id');
    }

    public function reemplazada_por()
    {
        return $this->belongsTo(Factura::class, 'fac_reemplazada_por_id', 'fac_id');
    }

    public function presentaciones()
    {
        return $this->hasMany(Presentacion::class, 'pre_fac_id', $this->getKeyName());
    }

    public function ultimaPresentacion()
    {
        return $this->hasOne(Presentacion::class, 'pre_fac_id', $this->getKeyName())->ofMany(['pre_fecha' => 'max', 'pre_id' => 'max']);
    }

    public function imputaciones()
    {
        return $this->hasMany(CobroImputacion::class, 'imp_fac_id', $this->getKeyName());
    }

    public function recibos()
    {
        return $this->hasMany(ReciboCobro::class, 'rec_fac_id', $this->getKeyName());
    }
}
