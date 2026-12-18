<?php

namespace App\Services;

use App\Models\AuditoriaLog;
use App\Models\Clinica;
use App\Models\ObraSocial;
use Illuminate\Support\Carbon;

class HistoryPresenter
{
    private ?array $coverageNames = null;

    private ?array $clinicNames = null;

    private function decode($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            return json_decode($value, true) ?: [];
        }

        return [];
    }

    private function date($value): string
    {
        return $value ? Carbon::parse($value)->format('d/m/Y') : '—';
    }

    private function fields(array $row, string $entity): array
    {
        $this->coverageNames ??= ObraSocial::pluck('os_nombre', 'os_id')->all();
        $this->clinicNames ??= Clinica::pluck('cli_nombre', 'cli_id')->all();
        if ($entity === 'pacientes') {
            $context = $row['_contexto'] ?? [];

            return ['Nombre' => $row['pac_nombre_completo'] ?? null, 'DNI' => $row['pac_dni'] ?? null, 'Obra social' => $context['obra_social'] ?? ($this->coverageNames[$row['pac_os_id'] ?? 0] ?? '—'), 'Sede' => $context['sede'] ?? ($this->clinicNames[$row['pac_cli_id'] ?? 0] ?? '—'), 'Afiliado' => $row['pac_numero_afiliado'] ?? null, 'Estado' => ($row['pac_estado'] ?? null) === 'baja' ? 'De baja' : 'Activo', 'Sesiones al mes' => $row['pac_sesiones_autorizadas'] ?? null, 'Fecha de baja' => $this->date($row['pac_fecha_baja'] ?? null), 'Nota de estado' => $row['pac_nota_estado'] ?? null];
        }
        if ($entity === 'cobros_bancarios') {
            $context = $this->decode($row['cob_contexto'] ?? null);
            $event = $row['_contexto'] ?? [];

            return ['Obra social' => $context['obra_social'] ?? ($this->coverageNames[$row['cob_os_id'] ?? 0] ?? '—'), 'Banco' => $row['cob_banco'] ?? null, 'OP' => $row['cob_op_numero'] ?? null, 'Lote' => $row['cob_referencia_lote'] ?? null, 'Acreditación UTC' => $row['cob_acreditado_at'] ?? null, 'Bruto' => $row['cob_importe_bruto_liquidado'] ?? null, 'Retenciones' => $row['cob_retenciones'] ?? null, 'Neto' => $row['cob_importe_neto_acreditado'] ?? null, 'Canal de recibo' => ['portal' => 'Portal', 'email' => 'Email', 'presencial_postal' => 'Presencial / correo postal'][$context['recibo_canal'] ?? ''] ?? null, 'Destino de recibo' => $context['recibo_destino'] ?? null, 'Instrucciones de recibo' => $context['recibo_instrucciones'] ?? null, 'Observaciones' => $row['cob_observaciones'] ?? null, 'Importe distribuido' => $event['importe_distribuido'] ?? null, 'Comprobante desimputado' => $event['comprobante'] ?? null, 'Importe desimputado' => $event['importe_desimputado'] ?? null, 'Motivo' => $event['motivo'] ?? null, 'Saldo sin imputar' => $event['saldo_sin_imputar'] ?? null, 'Original adjunto' => $event['archivo'] ?? null, 'SHA-256' => $event['sha256'] ?? null];
        }
        if ($entity === 'liquidaciones_clinicas') {
            $event = $row['_contexto'] ?? [];

            return ['Rendición' => $row['liq_id'] ?? null, 'Fecha' => $this->date($row['liq_fecha_rendicion'] ?? null), 'Total entregado' => $row['liq_monto_entregado'] ?? null, 'Referencia de hoja' => $row['liq_referencia_hoja'] ?? null, 'Observaciones' => $row['liq_observaciones'] ?? null, 'Comprobante adjunto' => $event['archivo'] ?? null, 'SHA-256' => $event['sha256'] ?? null];
        }
        if ($entity === 'recibos_cobro') {
            $context = $row['_contexto'] ?? [];

            return ['Estado' => ReceiptTaskService::STATES[$row['rec_estado'] ?? ''] ?? null, 'Fecha límite UTC' => $row['rec_fecha_limite'] ?? null, 'Envío UTC' => $row['rec_fecha_envio'] ?? null, 'Fecha del evento UTC' => $context['fecha'] ?? null, 'Canal' => $context['canal'] ?? null, 'Destino' => $context['destino'] ?? null, 'Observación de entrega' => $context['observaciones'] ?? null, 'Motivo' => $context['motivo'] ?? null, 'Comprobante' => $context['comprobante'] ?? null, 'Paciente' => $context['paciente'] ?? null, 'Obra social' => $context['obra_social'] ?? null, 'Archivo original' => $context['archivo'] ?? null, 'SHA-256' => $context['sha256'] ?? null, 'OP' => $context['op'] ?? null, 'Plazo en horas corridas' => $context['plazo_horas'] ?? null, 'Acreditación UTC' => $context['acreditado_at'] ?? null];
        }
        if ($entity === 'facturas') {
            $context = $this->decode($row['fac_contexto'] ?? null);

            return ['Comprobante' => ($row['fac_tipo'] ?? '').' '.($row['fac_punto_venta'] ?? '').'-'.($row['fac_numero'] ?? ''), 'Paciente' => $context['paciente'] ?? 'Institucional', 'Obra social' => $context['obra_social'] ?? null, 'Sede' => $context['sede'] ?? null, 'Período' => $row['fac_periodo'] ?? null, 'Importe real' => $row['fac_importe_bruto'] ?? null, 'Sesiones' => $row['fac_sesiones'] ?? null, 'Estado' => InvoiceService::STATES[$row['fac_estado'] ?? ''] ?? null, 'Descripción' => $row['fac_descripcion'] ?? null, 'NC de factura' => $row['fac_nc_de_id'] ?? null, 'Factura de reemplazo' => $row['_contexto']['reemplazo'] ?? $row['fac_reemplazada_por_id'] ?? null, 'Antecedente reemplazado' => $row['_contexto']['antecedente'] ?? null, 'Modalidad' => $row['_contexto']['modalidad'] ?? null, 'Motivo del reemplazo' => $row['fac_reemplazo_motivo'] ?? (isset($row['_contexto']['reemplazo']) || isset($row['_contexto']['antecedente']) ? ($row['_contexto']['motivo'] ?? null) : null), 'Motivo de corrección' => ! isset($row['_contexto']['reemplazo']) && ! isset($row['_contexto']['antecedente']) ? ($row['_contexto']['motivo'] ?? null) : null, 'Importe cobrado' => $row['_contexto']['cobrado'] ?? null, 'Saldo tras el pago' => $row['_contexto']['saldo'] ?? null, 'OP del pago' => $row['_contexto']['op'] ?? null, 'Original adjunto' => $row['_contexto']['archivo'] ?? null, 'SHA-256 del adjunto' => $row['_contexto']['sha256'] ?? null];
        }
        if ($entity === 'documentos_periodo') {
            $context = $this->decode($row['doc_contexto'] ?? null);

            return ['Nombre original' => $row['doc_nombre_original'] ?? null, 'Tipo' => DocumentService::TYPES[$row['doc_tipo'] ?? ''] ?? null,
                'Período' => $row['doc_periodo'] ?? 'Original de autorización', 'Paciente' => $context['paciente'] ?? null, 'DNI' => $context['dni'] ?? null,
                'Obra social' => $context['obra_social'] ?? null, 'Autorización' => $context['autorizacion'] ?? null,
                'Huella SHA-256' => $row['doc_sha256'] ?? null, 'Observaciones' => $row['doc_observaciones'] ?? null];
        }
        if ($entity === 'horarios_paciente') {
            $context = $row['_contexto'] ?? [];

            return ['Paciente' => $context['paciente'] ?? null, 'Sede' => $context['sede'] ?? null,
                'Autorización' => $context['autorizacion'] ?? null, 'Día' => WeeklyScheduleRules::DAYS[$row['hor_dia'] ?? 0] ?? null,
                'Inicio' => isset($row['hor_inicio']) ? substr($row['hor_inicio'], 0, 5) : null,
                'Fin' => isset($row['hor_fin']) ? substr($row['hor_fin'], 0, 5) : null, 'Duración (minutos)' => $row['hor_duracion'] ?? null,
                'Vigencia desde' => $this->date($row['hor_desde'] ?? null), 'Vigencia hasta' => $this->date($row['hor_hasta'] ?? null),
                'Estado' => ($row['hor_estado'] ?? null) === 'cancelado' ? 'Cancelado' : 'Programado', 'Motivo del cambio' => $row['hor_motivo'] ?? null, 'Observaciones' => $row['hor_notas'] ?? null];
        }
        $confirmed = $this->decode($row['aut_datos_confirmados'] ?? null);
        $manual = $this->decode($row['aut_datos_cargados'] ?? null);
        $data = $manual ?: $confirmed;

        return ['Número' => $row['aut_numero'] ?? null, 'Obra social' => $confirmed['obra_social']['nombre'] ?? $row['_contexto']['obra_social'] ?? ($this->coverageNames[$row['aut_os_id'] ?? 0] ?? '—'), 'Vigencia desde' => $this->date($row['aut_vigente_desde'] ?? null), 'Vigencia hasta' => $this->date($row['aut_vigente_hasta'] ?? null), 'Prestación' => $data['prestacion'] ?? null, 'Sesiones' => $data['sesiones'] ?? null, 'Unidad' => $data['unidad'] ?? null, 'Condiciones' => $data['condiciones'] ?? null, 'Afiliado' => $data['numero_afiliado'] ?? null, 'Estado' => ($row['aut_estado'] ?? null) === 'validada' ? 'Validada' : 'Pendiente de validar', 'Motivo de corrección' => $row['aut_motivo_revision'] ?? null, 'Renueva autorización' => $row['aut_renueva_id'] ?? null];
    }

    public function changes(AuditoriaLog $log): array
    {
        $before = $log->aud_valores_anteriores ? $this->fields($log->aud_valores_anteriores, $log->aud_entidad) : [];
        $after = $this->fields($log->aud_valores_nuevos ?? [], $log->aud_entidad);
        $changes = [];
        foreach ($after as $label => $value) {
            $old = $before[$label] ?? null;
            $old = $old === null || $old === '' ? '—' : (string) $old;
            $new = $value === null || $value === '' ? '—' : (string) $value;
            if ($old !== $new) {
                $changes[] = ['label' => $label, 'before' => $old, 'after' => $new];
            }
        }

        return $changes;
    }

    public function action(string $action): string
    {
        return match ($action) {
            'reemplazo_comprobante' => 'Vínculo de reemplazo', 'antecedente_reemplazado' => 'Antecedente reemplazado',
            'desimputacion_cobro' => 'Desimputación de cobro', 'anulacion_imputacion' => 'Anulación de imputación', 'tarea_recibo_anulada' => 'Tarea de recibo anulada', 'reapertura_recibo' => 'Reapertura de recibo',
            'registro_comprobante' => 'Registro de comprobante', 'registro_nc_total' => 'Registro de NC total', 'anulacion_nc' => 'Anulación por NC', 'adjunto_comprobante' => 'Original adjunto', 'estado_presentacion' => 'Estado de presentación',
            'carga_documento' => 'Carga de documento', 'cancelacion' => 'Cancelación', 'edicion' => 'Edición', 'renovacion' => 'Renovación', 'correccion' => 'Corrección', 'alta_validada' => 'Alta y validación','renovacion_validada' => 'Renovación validada','correccion_validada' => 'Corrección y validación','edicion_validada' => 'Validación','reactivacion' => 'Reactivación',default => mb_convert_case(str_replace('_', ' ', $action), MB_CASE_TITLE)
        };
    }
}
