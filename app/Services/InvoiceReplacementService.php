<?php

namespace App\Services;

use App\Models\ComisionDetalle;
use App\Models\Factura;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InvoiceReplacementService
{
    public function link(int $sourceId, int $targetId, mixed $reason, mixed $confirmed, string $version): Factura
    {
        Gate::authorize('create', Factura::class);
        $data = Validator::make(['target_id' => $targetId, 'reason' => is_string($reason) ? trim($reason) : $reason, 'confirmed' => $confirmed, 'version' => $version], [
            'target_id' => 'required|integer|min:1', 'reason' => 'required|string|min:5|max:3000', 'confirmed' => 'accepted', 'version' => 'required|string|size:64',
        ], ['confirmed.accepted' => 'Revisá ambos comprobantes y confirmá el vínculo.'], ['reason' => 'motivo', 'target_id' => 'factura nueva'])->validate();

        return DB::transaction(function () use ($sourceId, $targetId, $data) {
            // Serializes the complete graph: disjoint row pairs can otherwise create a long cycle.
            $mutex = DB::table('configuraciones')->where('cfg_clave', 'facturas_reemplazo_mutex')->lockForUpdate()->first();
            if (! $mutex) {
                throw new \RuntimeException('Falta el bloqueo de reemplazos. Verificá las migraciones.');
            }
            $rows = Factura::whereIn('fac_id', [$sourceId, $targetId])->orderBy('fac_id')->lockForUpdate()->get()->keyBy('fac_id');
            $source = $rows->get($sourceId);
            $target = $rows->get($targetId);
            if (! $source || ! $target) {
                throw ValidationException::withMessages(['record' => 'Uno de los comprobantes ya no está disponible. Volvé a abrir la comparación.']);
            }
            $this->checkPair($source, $target);
            if ($source->fac_reemplazada_por_id) {
                if ($source->fac_reemplazada_por_id === $targetId && $source->fac_reemplazo_usu_id === Auth::id() && $source->fac_reemplazo_motivo === $data['reason']) {
                    return $source;
                }
                throw ValidationException::withMessages(['record' => 'La factura ya tiene un reemplazo registrado. El vínculo existente se conserva.']);
            }
            if (! hash_equals(self::version($source, $target), $data['version'])) {
                throw ValidationException::withMessages(['record' => 'Cambió uno de los comprobantes. Volvé a revisar la comparación antes de confirmar.']);
            }
            $credit = $source->notaCredito()->first();
            $withoutCredit = false;
            if ($source->fac_estado === 'anulada_nc') {
                if (! $credit || $credit->fac_tipo !== 'NC' || $credit->fac_importe_bruto !== $source->fac_importe_bruto) {
                    throw ValidationException::withMessages(['record' => 'Falta la NC total válida correspondiente a la factura anulada.']);
                }
            } elseif (in_array($source->fac_estado, ['emitida', 'presentada', 'observada', 'aprobada'], true) && ! $credit) {
                $withoutCredit = true;
            } else {
                throw ValidationException::withMessages(['record' => 'Solo podés reemplazar facturas exigibles sin cobros o facturas anuladas con NC total.']);
            }
            if ($source->imputaciones()->exists() || $source->recibos()->exists() || ComisionDetalle::where('com_fac_id', $sourceId)->exists()) {
                throw ValidationException::withMessages(['record' => 'La factura anterior tiene movimientos contables. Requiere revisión; no se transfieren movimientos al reemplazo.']);
            }
            $this->checkCycle($source, $target);
            $before = $source->getAttributes();
            $source->fill(['fac_reemplazada_por_id' => $targetId, 'fac_estado' => 'reemplazada', 'fac_reemplazo_motivo' => $data['reason'], 'fac_reemplazo_at' => now(), 'fac_reemplazo_usu_id' => Auth::id()])->save();
            $mode = $withoutCredit ? 'Reemplazo administrativo sin NC' : 'Con NC total';
            app(AuditService::class)->record($source, 'reemplazo_comprobante', $before, ['despues' => ['reemplazo' => $target->identificacion, 'motivo' => $data['reason'], 'modalidad' => $mode]]);
            app(AuditService::class)->record($target, 'antecedente_reemplazado', $target->getAttributes(), ['despues' => ['antecedente' => $source->identificacion, 'motivo' => $data['reason'], 'modalidad' => $mode]]);

            return $source->fresh();
        }, 3);
    }

    private function checkCycle(Factura $source, Factura $target): void
    {
        $seen = [$source->fac_id => true];
        $cursor = $target;
        while ($cursor) {
            if (isset($seen[$cursor->fac_id])) {
                throw ValidationException::withMessages(['target_id' => 'Este vínculo formaría un ciclo entre comprobantes. Revisá los antecedentes.']);
            }
            $seen[$cursor->fac_id] = true;
            $next = $cursor->fac_reemplazada_por_id;
            $cursor = $next ? Factura::find($next) : null;
            if ($next && ! $cursor) {
                throw ValidationException::withMessages(['target_id' => 'La cadena tiene una referencia no disponible. Requiere revisión.']);
            }
        }
    }

    public function preview(int $sourceId, int $targetId): array
    {
        Gate::authorize('create', Factura::class);
        $source = Factura::findOrFail($sourceId);
        $target = Factura::findOrFail($targetId);
        $this->checkPair($source, $target);

        return ['source' => $source, 'target' => $target, 'version' => self::version($source, $target), 'comparison' => $this->comparison($source, $target)];
    }

    private function checkPair(Factura $source, Factura $target): void
    {
        if ($source->is($target) || $source->fac_tipo !== 'FC' || $target->fac_tipo !== 'FC') {
            throw ValidationException::withMessages(['target_id' => 'Elegí dos Facturas C distintas. Una NC no es un comprobante de reemplazo.']);
        }
    }

    public static function version(Factura $source, Factura $target): string
    {
        return hash('sha256', InvoiceService::version($source).':'.InvoiceService::version($target));
    }

    public function comparison(Factura $source, Factura $target): array
    {
        $fields = function (Factura $row): array {
            return ['Comprobante' => $row->identificacion, 'Tipo de atención' => $row->fac_es_institucional ? 'Institucional' : 'Ambulatoria',
                'Paciente' => $row->fac_contexto['paciente'] ?? ($row->fac_es_institucional ? 'Institucional' : 'Sin contexto histórico'),
                'DNI' => $row->fac_contexto['dni'] ?? '—', 'Obra social' => $row->fac_contexto['obra_social'] ?? 'Sin contexto histórico',
                'Sede' => $row->fac_contexto['sede'] ?? 'Sin contexto histórico', 'Fecha de emisión' => $row->fac_fecha_emision->format('d/m/Y'), 'Período' => $row->fac_periodo, 'Sesiones' => (string) $row->fac_sesiones,
                'Importe real' => '$ '.ExactDecimal::display($row->fac_importe_bruto), 'Estado' => InvoiceService::STATES[$row->fac_estado]];
        };
        $left = $fields($source);
        $right = $fields($target);
        $comparison = [];
        foreach ($left as $label => $value) {
            $comparison[] = ['label' => $label, 'source' => $value, 'target' => $right[$label], 'different' => $value !== $right[$label]];
        }

        return $comparison;
    }
}
