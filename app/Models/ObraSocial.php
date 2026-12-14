<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ObraSocial extends Model
{
    protected $table = 'obras_sociales';

    protected $primaryKey = 'os_id';

    const CREATED_AT = 'os_created_at';

    const UPDATED_AT = 'os_updated_at';

    protected $guarded = ['os_id'];

    protected function casts(): array
    {
        return ['os_requiere_recibo' => 'boolean', 'os_porcentaje_facturacion' => 'decimal:2', 'os_retencion_estimada_pct' => 'decimal:2'];
    }

    public function pacientes()
    {
        return $this->hasMany(Paciente::class, 'pac_os_id', $this->getKeyName());
    }

    public function facturas()
    {
        return $this->hasMany(Factura::class, 'fac_os_id', $this->getKeyName());
    }

    public function presentacionCanal(): ?string
    {
        if (in_array($this->os_presentacion_canal, ['portal', 'email'], true)) {
            return $this->os_presentacion_canal;
        }
        if ($this->os_portal_url && ! $this->os_email_facturacion) {
            return 'portal';
        }
        if ($this->os_email_facturacion && ! $this->os_portal_url) {
            return 'email';
        }
        if ($this->os_portal_url) {
            return 'portal';
        }

        return null;
    }

    public function presentacionDestino(?string $channel = null): ?string
    {
        $resolved = $channel ?: $this->presentacionCanal();
        if ($resolved === 'portal') {
            return $this->os_portal_url ?: null;
        }
        if ($resolved === 'email') {
            return $this->os_email_facturacion ?: null;
        }

        return $this->os_portal_url ?: ($this->os_email_facturacion ?: null);
    }
}
