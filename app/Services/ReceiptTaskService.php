<?php

namespace App\Services;

use App\Models\CobroBancario;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\ReciboCobro;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ReceiptTaskService
{
    public const STATES = ['sin_solicitud' => 'Pendiente de envío', 'solicitado' => 'Solicitado (histórico)', 'enviado' => 'Enviado', 'confirmado' => 'Confirmado'];

    /** Called by allocation, inside its transaction. Can safely retry without duplicating history. */
    public function forAllocation(CobroImputacion $allocation): ?ReciboCobro
    {
        Gate::authorize('create', CobroBancario::class);

        return DB::transaction(function () use ($allocation) {
            if (! DB::table('configuraciones')->where('cfg_clave', 'cobros_mutex')->lockForUpdate()->first()) {
                throw new \RuntimeException('Falta el bloqueo interno de cobros.');
            }
            $stored = CobroImputacion::findOrFail($allocation->getKey());
            $bank = CobroBancario::lockForUpdate()->findOrFail($stored->imp_cob_id);
            $invoice = Factura::lockForUpdate()->findOrFail($stored->imp_fac_id);
            if ($invoice->fac_tipo !== 'FC' || $invoice->fac_estado !== 'cobrada' || $invoice->fac_reemplazada_por_id || $bank->cob_os_id !== $invoice->fac_os_id || $stored->imp_monto_asignado !== $invoice->fac_importe_bruto) {
                throw new \LogicException('La tarea requiere una factura cobrada completa y su acreditación correspondiente.');
            }
            $deadline = app(ReceiptDeadline::class)->inspect($bank);
            if ($deadline['required'] !== true) {
                return null;
            }
            $existing = ReciboCobro::where('rec_cob_id', $bank->cob_id)->where('rec_fac_id', $invoice->fac_id)->first();
            if ($existing) {
                return $existing;
            }
            $task = ReciboCobro::create(['rec_cob_id' => $bank->cob_id, 'rec_fac_id' => $invoice->fac_id, 'rec_estado' => 'sin_solicitud', 'rec_fecha_limite' => $deadline['deadline'], 'rec_fecha_solicitud' => null, 'rec_fecha_envio' => null]);
            app(AuditService::class)->record($task, 'tarea_recibo_creada', null, ['despues' => ['comprobante' => $invoice->identificacion, 'paciente' => $invoice->fac_contexto['paciente'] ?? 'Institucional', 'obra_social' => $bank->cob_contexto['obra_social'] ?? null, 'op' => $bank->cob_op_numero, 'plazo_horas' => $deadline['hours'], 'acreditado_at' => $bank->cob_acreditado_at?->toIso8601String()]]);

            return $task;
        }, 3);
    }
}
