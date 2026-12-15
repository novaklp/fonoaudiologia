<?php

namespace App\Services;

use App\Models\Autorizacion;
use App\Models\Clinica;
use App\Models\ComisionDetalle;
use App\Models\Configuracion;
use App\Models\DocumentoPeriodo;
use App\Models\Factura;
use App\Models\ObraSocial;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\ResolucionArancelaria;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public const STATES = ['emitida' => 'Emitida', 'presentada' => 'Presentada', 'observada' => 'Observada', 'aprobada' => 'Aprobada', 'cobrada' => 'Cobrada', 'anulada_nc' => 'Anulada por NC', 'reemplazada' => 'Reemplazada'];

    private function token(string $token): void
    {
        Validator::make(['token' => $token], ['token' => 'required|uuid'])->validate();
    }

    private function duplicate(\Throwable $error): never
    {
        if ($error instanceof UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['record' => 'El comprobante o la solicitud ya están registrados. Recargá el listado antes de volver a cargarlo.']);
        }
        throw $error;
    }

    private function document(?int $id, ?int $patientId, string $period): ?DocumentoPeriodo
    {
        if (! $id) {
            return null;
        }
        $doc = DocumentoPeriodo::lockForUpdate()->findOrFail($id);
        if (! $patientId || $doc->doc_pac_id !== $patientId || $doc->doc_periodo !== $period || $doc->doc_tipo !== 'factura') {
            throw ValidationException::withMessages(['document_id' => 'Seleccioná un comprobante adjunto del mismo paciente y período.']);
        }

        return $doc;
    }

    public function register(array $input, string $token): Factura
    {
        Gate::authorize('create', Factura::class);
        $this->token($token);
        $data = app(InvoiceData::class)->validate($input);
        try {
            return DB::transaction(function () use ($data, $token) {
                $patient = ! empty($data['patient_id']) ? Paciente::lockForUpdate()->findOrFail($data['patient_id']) : null;
                if ($patient && $patient->pac_estado !== 'activo') {
                    throw ValidationException::withMessages(['patient_id' => 'El paciente '.$patient->pac_nombre_completo.' figura inactivo en el sistema. Solo se permite facturar a pacientes activos.']);
                }
                $existing = Factura::where('fac_carga_id', $token)->first();
                if ($existing) {
                    if ($existing->fac_usu_id === Auth::id() && self::sameInput($existing->fac_contexto['entrada'] ?? [], $data) && $existing->fac_tipo === 'FC') {
                        return $existing;
                    }
                    throw ValidationException::withMessages(['record' => 'La solicitud ya fue usada con otros datos. Abrí una nueva carga.']);
                }
                $clinic = Clinica::findOrFail($data['clinic_id']);
                $coverage = ObraSocial::findOrFail($data['coverage_id']);
                $auth = ! empty($data['authorization_id']) ? Autorizacion::lockForUpdate()->findOrFail($data['authorization_id']) : null;
                if ($auth && (! $patient || $auth->aut_pac_id !== $patient->pac_id || $auth->aut_os_id !== $coverage->os_id)) {
                    throw ValidationException::withMessages(['authorization_id' => 'La autorización debe corresponder al paciente y a la obra social del comprobante.']);
                }
                $doc = $this->document($data['document_id'] ?? null, $patient?->pac_id, $data['period']);
                $resolution = ! empty($data['resolution_id']) ? ResolucionArancelaria::findOrFail($data['resolution_id']) : null;
                $warnings = [];
                if (empty($data['cae'])) {
                    $warnings[] = 'CAE sin transcribir: verificar contra el original.';
                }
                if ($patient && ! $auth) {
                    $warnings[] = 'Sin autorización vinculada: revisar el respaldo del período.';
                }
                if ($auth) {
                    if ($auth->aut_estado !== 'validada') {
                        $warnings[] = 'La autorización está pendiente de validación humana.';
                    }
                    $start = $data['period'].'-01';
                    $end = CarbonImmutable::parse($start)->endOfMonth()->toDateString();
                    if (! $auth->aut_vigente_desde || ! $auth->aut_vigente_hasta || $auth->aut_vigente_desde->toDateString() > $start || $auth->aut_vigente_hasta->toDateString() < $end) {
                        $warnings[] = 'La vigencia de la autorización no cubre todo el período: revisar las fechas de las prestaciones.';
                    }
                    $confirmed = $auth->aut_datos_confirmados ?? [];
                    if (($confirmed['unidad'] ?? null) === 'mes' && isset($confirmed['sesiones']) && (int) $data['sessions'] > (int) $confirmed['sesiones']) {
                        $warnings[] = 'Las sesiones del comprobante superan las sesiones mensuales confirmadas de esta autorización.';
                    }
                    if (($confirmed['unidad'] ?? null) === 'semana') {
                        $warnings[] = 'Autorización semanal: verificar las sesiones realizadas; no se convierten semanas a meses.';
                    }
                }
                if ($resolution) {
                    if ($resolution->res_anio.'-'.str_pad((string) $resolution->res_mes, 2, '0', STR_PAD_LEFT) !== $data['period']) {
                        $warnings[] = 'La resolución elegida pertenece a otro período.';
                    }
                    if (ExactDecimal::minor($resolution->res_valor_sesion) !== ExactDecimal::minor($data['unit_value'])) {
                        $warnings[] = 'El valor unitario registrado difiere de la resolución seleccionada.';
                    }
                }
                if ($patient && (int) $data['sessions'] > 0) {
                    $expected = BigDecimal::of($data['unit_value'])->multipliedBy((string) $data['sessions'])->multipliedBy($data['percentage']);
                    if (! $expected->isEqualTo(BigDecimal::of($data['amount'])->multipliedBy('100'))) {
                        $warnings[] = 'El importe real difiere de sesiones × valor unitario × porcentaje. Se conserva el comprobante sin recalcular ni redondear.';
                    }
                }
                if (! $doc) {
                    $warnings[] = 'Sin original vinculado. El registro no acredita verificación documental.';
                }
                $fiscal = Configuracion::where('cfg_grupo', 'fiscal')->pluck('cfg_valor', 'cfg_clave')->all();
                if (empty($fiscal['cuit']) || empty($fiscal['razon_social'])) {
                    $warnings[] = 'Configuración fiscal incompleta al registrar: verificar contra el original.';
                }
                $context = ['entrada' => $data, 'paciente' => $patient?->pac_nombre_completo, 'dni' => $patient?->pac_dni, 'afiliado' => $auth?->aut_datos_confirmados['numero_afiliado'] ?? $patient?->pac_numero_afiliado,
                    'sede' => $clinic->cli_nombre, 'porcentaje_comision_sede' => $clinic->cli_porcentaje_comision, 'obra_social' => $coverage->os_nombre, 'cuit_obra_social' => $coverage->os_cuit, 'fiscal' => $fiscal,
                    'autorizacion' => $auth ? ['id' => $auth->aut_id, 'numero' => $auth->aut_numero, 'desde' => $auth->aut_vigente_desde?->toDateString(), 'hasta' => $auth->aut_vigente_hasta?->toDateString(), 'estado' => $auth->aut_estado, 'confirmado' => $auth->aut_datos_confirmados] : null,
                    'resolucion' => $resolution ? ['id' => $resolution->res_id, 'codigo' => $resolution->res_codigo, 'valor' => $resolution->res_valor_sesion] : null, 'advertencias' => $warnings];
                $invoice = Factura::create(['fac_tipo' => 'FC', 'fac_pac_id' => $patient?->pac_id, 'fac_cli_id' => $clinic->cli_id, 'fac_os_id' => $coverage->os_id, 'fac_res_id' => $resolution?->res_id, 'fac_aut_id' => $auth?->aut_id, 'fac_doc_id' => $doc?->doc_id,
                    'fac_punto_venta' => $data['point'], 'fac_numero' => $data['number'], 'fac_cae' => $data['cae'] ?? null, 'fac_cae_vencimiento' => $data['cae_expires'] ?? null, 'fac_fecha_emision' => $data['issued_on'], 'fac_periodo' => $data['period'],
                    'fac_sesiones' => $data['sessions'], 'fac_valor_unitario' => $data['unit_value'], 'fac_importe_bruto' => $data['amount'], 'fac_porcentaje_aplicado' => $data['percentage'], 'fac_es_institucional' => $data['institutional'], 'fac_estado' => 'emitida',
                    'fac_descripcion' => $data['description'], 'fac_observaciones' => $data['notes'] ?? null, 'fac_contexto' => $context, 'fac_carga_id' => $token, 'fac_usu_id' => Auth::id()]);
                app(AuditService::class)->record($invoice, 'registro_comprobante');

                return $invoice->fresh();
            }, 3);
        } catch (\Throwable $error) {
            $this->duplicate($error);
        }
    }

    public function credit(int $id, array $input, string $token): Factura
    {
        Gate::authorize('create', Factura::class);
        $this->token($token);
        $data = app(InvoiceData::class)->validate($input, true);
        try {
            return DB::transaction(function () use ($id, $data, $token) {
                $source = Factura::lockForUpdate()->findOrFail($id);
                $existing = Factura::where('fac_carga_id', $token)->first();
                if ($existing) {
                    if ($existing->fac_tipo === 'NC' && $existing->fac_nc_de_id === $id && $existing->fac_usu_id === Auth::id() && self::sameInput($existing->fac_contexto['entrada_nc'] ?? [], $data)) {
                        return $existing;
                    }
                    throw ValidationException::withMessages(['record' => 'Esta solicitud ya fue utilizada con otros datos.']);
                }
                if ($source->fac_tipo !== 'FC' || in_array($source->fac_estado, ['anulada_nc', 'reemplazada', 'cobrada'], true) || $source->fac_reemplazada_por_id || $source->imputaciones()->exists() || $source->recibos()->exists() || ComisionDetalle::where('com_fac_id', $id)->exists()) {
                    throw ValidationException::withMessages(['record' => 'La factura ya está anulada/reemplazada o tiene movimientos contables. Requiere revisión antes de registrar una NC.']);
                }
                if ($data['issued_on'] < $source->fac_fecha_emision->toDateString()) {
                    throw ValidationException::withMessages(['issued_on' => 'La NC no puede ser anterior a la factura vinculada.']);
                }
                $doc = $this->document($data['document_id'] ?? null, $source->fac_pac_id, $source->fac_periodo);
                $credit = $source->replicate(['fac_reemplazada_por_id', 'fac_carga_id', 'fac_usu_id', 'fac_nc_de_id']);
                $context = $source->fac_contexto ?? [];
                $context['entrada_nc'] = $data;
                $context['fiscal'] = Configuracion::where('cfg_grupo', 'fiscal')->pluck('cfg_valor', 'cfg_clave')->all();
                $context['advertencias'] = [];
                if (! $doc) {
                    $context['advertencias'][] = 'NC sin original vinculado: verificar el respaldo documental.';
                }
                if (empty($data['cae'])) {
                    $context['advertencias'][] = 'CAE de la NC sin transcribir: verificar contra el original.';
                }
                $context['factura_anulada'] = $source->identificacion;
                $credit->fill(['fac_tipo' => 'NC', 'fac_nc_de_id' => $id, 'fac_doc_id' => $doc?->doc_id, 'fac_punto_venta' => $data['point'], 'fac_numero' => $data['number'], 'fac_cae' => $data['cae'] ?? null, 'fac_cae_vencimiento' => $data['cae_expires'] ?? null,
                    'fac_fecha_emision' => $data['issued_on'], 'fac_estado' => 'emitida', 'fac_descripcion' => $data['description'], 'fac_observaciones' => $data['notes'] ?? null, 'fac_contexto' => $context, 'fac_carga_id' => $token, 'fac_usu_id' => Auth::id()])->save();
                $before = $source->getAttributes();
                $source->fac_estado = 'anulada_nc';
                $source->save();
                app(AuditService::class)->record($credit, 'registro_nc_total');
                app(AuditService::class)->record($source, 'anulacion_nc', $before);

                return $credit->fresh();
            }, 3);
        } catch (\Throwable $error) {
            $this->duplicate($error);
        }
    }

    public function present(int $id, array $input, string $version): Presentacion
    {
        Gate::authorize('create', Factura::class);
        $data = Validator::make(array_intersect_key($input, array_flip(['date', 'channel', 'destination', 'status', 'notes'])), [
            'date' => 'required|date_format:Y-m-d\TH:i|before_or_equal:'.now(config('consultorio.timezone'))->format('Y-m-d H:i:s'),
            'channel' => 'required|in:portal,email,whatsapp,otro', 'destination' => 'required|string|max:255', 'status' => 'required|in:'.implode(',', array_keys(Presentacion::STATES)), 'notes' => 'nullable|required_if:status,observada|string|max:5000'], [], ['date' => 'fecha', 'channel' => 'canal', 'destination' => 'destino', 'status' => 'situación comprobada', 'notes' => 'observaciones'])->validate();

        return DB::transaction(function () use ($id, $data, $version) {
            $invoice = Factura::lockForUpdate()->findOrFail($id);
            if (! hash_equals(self::version($invoice), $version)) {
                throw ValidationException::withMessages(['record' => 'El comprobante cambió. Cerrá y abrí nuevamente para conservar el último estado.']);
            }
            if ($invoice->fac_tipo !== 'FC' || in_array($invoice->fac_estado, ['anulada_nc', 'reemplazada', 'cobrada'], true)) {
                throw ValidationException::withMessages(['record' => 'Este comprobante no admite presentaciones en su estado actual.']);
            }
            $date = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['date'], config('consultorio.timezone'))->utc();
            if ($date->setTimezone(config('consultorio.timezone'))->toDateString() < $invoice->fac_fecha_emision->toDateString()) {
                throw ValidationException::withMessages(['date' => 'La presentación no puede ser anterior a la emisión.']);
            }
            $last = $invoice->presentaciones()->orderByDesc('pre_fecha')->first();
            if ($last && $date->lt($last->pre_fecha)) {
                throw ValidationException::withMessages(['date' => 'La novedad debe ser posterior o igual a la última registrada. El historial anterior se conserva.']);
            }
            $row = Presentacion::create(['pre_fac_id' => $id, 'pre_fecha' => $date, 'pre_canal' => $data['channel'], 'pre_destino' => $data['destination'], 'pre_estado_portal' => $data['status'], 'pre_observacion' => $data['notes'] ?? null]);
            $before = $invoice->getAttributes();
            $invoice->fac_estado = ['enviada' => 'presentada', 'recibida' => 'presentada', 'en_auditoria' => 'presentada', 'observada' => 'observada', 'aprobada' => 'aprobada'][$data['status']];
            $invoice->save();
            app(AuditService::class)->record($row, 'presentacion');
            app(AuditService::class)->record($invoice, 'estado_presentacion', $before);

            return $row;
        }, 3);
    }

    private static function sameInput(array $left, array $right): bool
    {
        ksort($left);
        ksort($right);

        return $left === $right;
    }

    public static function version(Factura $row): string
    {
        $values = $row->getRawOriginal();
        ksort($values);
        foreach ($values as &$value) {
            if ($value !== null) {
                $value = (string) $value;
            }
        }
        unset($value);

        return hash('sha256', json_encode([$values, (string) $row->presentaciones()->max('pre_id')], JSON_THROW_ON_ERROR));
    }
}
