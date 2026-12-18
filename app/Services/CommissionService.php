<?php

namespace App\Services;

use App\Models\Clinica;
use App\Models\CobroBancario;
use App\Models\CobroImputacion;
use App\Models\ComisionDetalle;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CommissionService
{
    public static function reference(string $base, string $percentage): string
    {
        return (string) BigDecimal::of($base)->multipliedBy($percentage)->multipliedBy('0.01')->stripTrailingZeros();
    }

    public static function suggestedAmount(string $base, string $percentage): string
    {
        return (string) BigDecimal::of($base)->multipliedBy($percentage)->multipliedBy('0.01')->toScale(2, RoundingMode::HALF_UP);
    }

    private static function stable(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::stable(...), $value);
    }

    private static function hash(array $data): string
    {
        return hash('sha256', json_encode(self::stable($data), JSON_THROW_ON_ERROR));
    }

    public function pendingQuery(int $clinicId): Builder
    {
        Gate::authorize('viewAny', LiquidacionClinica::class);

        return Factura::with('imputaciones.cob')->where('fac_cli_id', $clinicId)->where('fac_tipo', 'FC')->where('fac_estado', 'cobrada')->whereNull('fac_reemplazada_por_id')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('comisiones_detalle')->where('com_tipo', 'normal')->where(function ($query) {
                    $query->whereColumn('com_fac_id', 'fac_id')->orWhere(fn ($query) => $query->whereNotNull('facturas.fac_pac_id')->whereColumn('com_pac_id', 'fac_pac_id')->whereColumn('com_periodo', 'fac_periodo'));
                });
            });
    }

    public function pendingSummaryByClinic(): Collection
    {
        Gate::authorize('viewAny', LiquidacionClinica::class);

        $invoices = Factura::with(['cli', 'imputaciones.cob'])
            ->where('fac_tipo', 'FC')
            ->where('fac_estado', 'cobrada')
            ->whereNull('fac_reemplazada_por_id')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('comisiones_detalle')->where('com_tipo', 'normal')->where(function ($query) {
                    $query->whereColumn('com_fac_id', 'fac_id')->orWhere(fn ($query) => $query->whereNotNull('facturas.fac_pac_id')->whereColumn('com_pac_id', 'fac_pac_id')->whereColumn('com_periodo', 'fac_periodo'));
                });
            })
            ->orderBy('fac_cli_id')
            ->orderBy('fac_periodo')
            ->get();

        return $invoices->groupBy('fac_cli_id')->map(function (Collection $group, $clinicId) {
            $clinic = $group->first()->cli;
            $grossMinor = 0;
            $estimatedMinor = 0;
            $banks = [];
            $validCount = 0;

            foreach ($group as $invoice) {
                $cand = $this->candidate($invoice);
                if ($cand['issue'] !== null) {
                    continue;
                }
                if ($cand['percentage'] === '0.00' && $clinic?->cli_es_propio) {
                    continue;
                }
                $validCount++;
                $grossMinor += ExactDecimal::minor($invoice->fac_importe_bruto);
                if ($cand['suggested_amount'] !== '') {
                    $estimatedMinor += ExactDecimal::minor($cand['suggested_amount']);
                }
                if ($cand['bank_id'] !== null) {
                    $banks[$cand['bank_id']] = true;
                }
            }

            if ($validCount === 0) {
                return null;
            }

            return [
                'clinic_id' => (int) $clinicId,
                'clinic_name' => $clinic?->cli_nombre ?? 'Clínica #'.$clinicId,
                'count' => $validCount,
                'banks_count' => count($banks),
                'gross_total' => CollectionService::decimal($grossMinor),
                'estimated_commission' => CollectionService::decimal($estimatedMinor),
            ];
        })->filter()->values();
    }

    private function source(Factura $invoice): array
    {
        if ($invoice->fac_tipo !== 'FC' || $invoice->fac_estado !== 'cobrada' || $invoice->fac_reemplazada_por_id) {
            throw ValidationException::withMessages(['record' => 'Seleccioná únicamente facturas cobradas completas, sin anulación ni reemplazo.']);
        }
        if (! preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $invoice->fac_periodo) || ExactDecimal::canonical($invoice->fac_importe_bruto) === null) {
            throw ValidationException::withMessages(['record' => 'El período o importe conservado de la factura requiere revisión.']);
        }
        $previous = ComisionDetalle::where(fn ($query) => $query->where('com_fac_id', $invoice->fac_id)->when($invoice->fac_pac_id, fn ($query) => $query->orWhere(fn ($query) => $query->where('com_pac_id', $invoice->fac_pac_id)->where('com_periodo', $invoice->fac_periodo))));
        if ($previous->exists()) {
            throw ValidationException::withMessages(['record' => 'La factura o el paciente/período ya tiene una comisión, anticipo o ajuste. Revisá su historia; no se duplica ni compensa automáticamente.']);
        }
        $allocations = $invoice->imputaciones;
        $allocation = $allocations->count() === 1 ? $allocations->first() : null;
        $bank = $allocation?->cob;
        if (! $allocation || ! $bank || $allocation->imp_monto_asignado !== $invoice->fac_importe_bruto || $invoice->fac_os_id !== $bank->cob_os_id) {
            throw ValidationException::withMessages(['record' => 'El cobro requiere revisión: debe existir una imputación completa y de la misma cobertura.']);
        }
        $raw = $invoice->fac_contexto['porcentaje_comision_sede'] ?? null;
        $percentage = is_string($raw) || is_int($raw) ? ExactDecimal::canonical((string) $raw) : null;
        if ($percentage === null || ExactDecimal::minor($percentage) > 10000) {
            throw ValidationException::withMessages(['record' => 'Falta un porcentaje histórico válido de clínica. No se toma el porcentaje actual.']);
        }

        return ['invoice' => $invoice, 'allocation' => $allocation, 'bank' => $bank, 'percentage' => $percentage];
    }

    public function candidate(Factura $invoice): array
    {
        Gate::authorize('viewAny', LiquidacionClinica::class);
        $row = [
            'id' => $invoice->fac_id,
            'invoice' => $invoice->identificacion,
            'patient' => $invoice->fac_contexto['paciente'] ?? 'Institucional / sin contexto',
            'coverage' => $invoice->fac_contexto['obra_social'] ?? 'Sin contexto histórico',
            'period' => $invoice->fac_periodo,
            'gross' => $invoice->fac_importe_bruto,
            'percentage' => null,
            'bank_id' => null,
            'bank_date' => null,
            'op' => '',
            'bank_net' => null,
            'suggested_base' => '',
            'suggested_amount' => '',
            'issue' => null,
        ];
        try {
            $source = $this->source($invoice);
            $bank = $source['bank'];
            $row['percentage'] = $source['percentage'];
            $row['bank_id'] = $bank->cob_id;
            $row['bank_date'] = $bank->cob_fecha_acreditacion->format('d/m/Y');
            $row['op'] = $bank->cob_op_numero;
            $row['bank_net'] = $bank->cob_importe_neto_acreditado;

            $grossMinor = ExactDecimal::minor($invoice->fac_importe_bruto);
            $bankNetMinor = ExactDecimal::minor($bank->cob_importe_neto_acreditado);
            $suggestedBase = CollectionService::decimal(min($grossMinor, $bankNetMinor));
            $row['suggested_base'] = $suggestedBase;
            $row['suggested_amount'] = ExactDecimal::minor($source['percentage']) > 0
                ? self::suggestedAmount($suggestedBase, $source['percentage'])
                : '';
        } catch (ValidationException $error) {
            $row['issue'] = collect($error->errors())->flatten()->first();
        }

        return $row;
    }

    private function input(array $input): array
    {
        $raw = array_replace(['ioma' => '0.00', 'private' => '0.00'], array_intersect_key($input, array_flip(['clinic_id', 'date', 'reference', 'notes', 'ioma', 'private', 'items'])));
        foreach (['ioma', 'private'] as $optionalMoney) {
            if ($raw[$optionalMoney] === null || trim((string) $raw[$optionalMoney]) === '') {
                $raw[$optionalMoney] = '0.00';
            }
        }
        $data = Validator::make($raw, [
            'clinic_id' => 'required|integer|exists:clinicas,cli_id', 'date' => 'required|date_format:Y-m-d',
            'reference' => 'nullable|string|max:255', 'notes' => 'nullable|string|max:5000',
            'ioma' => 'required|string', 'private' => 'required|string',
            'items' => 'required|array|min:1|max:100', 'items.*' => 'array:invoice_id,net_base,amount',
            'items.*.invoice_id' => 'required|integer|distinct', 'items.*.net_base' => 'required|string', 'items.*.amount' => 'required|string',
        ], [], ['clinic_id' => 'clínica', 'date' => 'fecha de rendición', 'ioma' => 'IOMA incluido', 'private' => 'particulares incluidos', 'items' => 'facturas seleccionadas', 'items.*.net_base' => 'base neta identificada', 'items.*.amount' => 'comisión final acordada'])->validate();
        if ($data['date'] > now(config('consultorio.timezone'))->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Registrá una rendición real, que no sea futura.']);
        }
        foreach (['ioma', 'private'] as $extraField) {
            $canonical = ExactDecimal::canonical((string) $data[$extraField]);
            if ($canonical === null) {
                throw ValidationException::withMessages([$extraField => 'Ingresá un importe válido (hasta dos decimales, sin separadores de miles).']);
            }
            $data[$extraField] = $canonical;
        }
        $data['clinic_id'] = (int) $data['clinic_id'];
        $data['reference'] = trim($data['reference'] ?? '');
        $data['notes'] = trim($data['notes'] ?? '');
        $data['items'] = array_values($data['items']);
        foreach ($data['items'] as $index => &$item) {
            $item['invoice_id'] = (int) $item['invoice_id'];
            foreach (['net_base', 'amount'] as $field) {
                $item[$field] = ExactDecimal::canonical($item[$field]);
                if ($item[$field] === null || ($field === 'amount' && ExactDecimal::minor($item[$field]) === 0)) {
                    throw ValidationException::withMessages(['items' => 'La factura #'.$item['invoice_id'].' necesita base neta e importe final válidos, sin separadores de miles. El importe final debe ser positivo.']);
                }
            }
        }
        unset($item);
        usort($data['items'], fn ($left, $right) => $left['invoice_id'] <=> $right['invoice_id']);

        return $data;
    }

    private function lock(): void
    {
        if (! DB::table('configuraciones')->where('cfg_clave', 'cobros_mutex')->lockForUpdate()->first()) {
            throw new \RuntimeException('Falta el bloqueo interno de cobros. Verificá las migraciones.');
        }
    }

    private function calculate(array $data): array
    {
        $clinic = Clinica::lockForUpdate()->findOrFail($data['clinic_id']);
        $invoices = Factura::with('imputaciones.cob')->whereIn('fac_id', array_column($data['items'], 'invoice_id'))->orderBy('fac_id')->lockForUpdate()->get()->keyBy('fac_id');
        $rows = $sources = $pairs = $netByBank = [];
        $total = 0;
        foreach ($data['items'] as $item) {
            $invoice = $invoices->get($item['invoice_id']);
            if (! $invoice || $invoice->fac_cli_id !== $clinic->cli_id) {
                throw ValidationException::withMessages(['items' => 'Todas las facturas seleccionadas deben pertenecer a la misma clínica de la rendición.']);
            }
            $source = $this->source($invoice);
            $pair = $invoice->fac_pac_id ? $invoice->fac_pac_id.'|'.$invoice->fac_periodo : 'FC|'.$invoice->fac_id;
            if (isset($pairs[$pair])) {
                throw ValidationException::withMessages(['items' => 'La selección repite paciente/período. Solo se admite una comisión normal para cada paciente y período.']);
            }
            $pairs[$pair] = true;
            $bank = $source['bank'];
            if ($data['date'] < $bank->cob_fecha_acreditacion->format('Y-m-d')) {
                throw ValidationException::withMessages(['date' => 'La rendición no puede ser anterior a la acreditación de una factura seleccionada.']);
            }
            if (ExactDecimal::minor($item['net_base']) > ExactDecimal::minor($invoice->fac_importe_bruto)) {
                throw ValidationException::withMessages(['items' => 'La base neta de '.$invoice->identificacion.' supera el importe completo del comprobante.']);
            }
            $netByBank[$bank->cob_id] = ($netByBank[$bank->cob_id] ?? 0) + ExactDecimal::minor($item['net_base']);
            $total += ExactDecimal::minor($item['amount']);
            $rows[] = ['id' => $invoice->fac_id, 'allocation_id' => $source['allocation']->imp_id, 'bank_id' => $bank->cob_id, 'invoice' => $invoice->identificacion,
                'patient_id' => $invoice->fac_pac_id, 'patient' => $invoice->fac_contexto['paciente'] ?? 'Institucional / sin contexto', 'period' => $invoice->fac_periodo,
                'coverage' => $invoice->fac_contexto['obra_social'] ?? 'Sin contexto histórico', 'op' => $bank->cob_op_numero, 'gross' => $invoice->fac_importe_bruto,
                'net_base' => $item['net_base'], 'percentage' => $source['percentage'], 'reference' => self::reference($item['net_base'], $source['percentage']), 'amount' => $item['amount']];
            $sources[] = [$invoice->getRawOriginal(), $source['allocation']->getRawOriginal(), $bank->getRawOriginal()];
        }
        foreach ($netByBank as $bankId => $selectedNet) {
            $ids = CobroImputacion::where('imp_cob_id', $bankId)->pluck('imp_fac_id');
            $previous = ComisionDetalle::whereIn('com_fac_id', $ids)->get();
            $used = 0;
            foreach ($previous as $commission) {
                if ($commission->com_tipo !== 'normal' || $commission->com_base_neta === null || ExactDecimal::canonical($commission->com_base_neta) === null) {
                    throw ValidationException::withMessages(['items' => 'La acreditación tiene comisiones anteriores sin base conocida, anticipos o ajustes. Requiere revisión; no se reparten ni compensan importes.']);
                }
                $used += ExactDecimal::minor($commission->com_base_neta);
            }
            $bank = CobroBancario::findOrFail($bankId);
            if ($used + $selectedNet > ExactDecimal::minor($bank->cob_importe_neto_acreditado)) {
                throw ValidationException::withMessages(['items' => 'Las bases netas ingresadas y ya rendidas superan el neto de la acreditación '.$bank->cob_op_numero.'. Revisá la identificación por factura; no se prorratea automáticamente.']);
            }
        }
        $iomaMinor = ExactDecimal::minor($data['ioma']);
        $privateMinor = ExactDecimal::minor($data['private']);
        $grandTotal = $total + $iomaMinor + $privateMinor;
        if ($grandTotal > 999999999999) {
            throw ValidationException::withMessages(['items' => 'El total supera el importe máximo de una rendición. Seleccioná un conjunto menor de comisiones completas.']);
        }

        return [
            'clinic' => $clinic->cli_nombre,
            'rows' => $rows,
            'items_total' => CollectionService::decimal($total),
            'ioma' => CollectionService::decimal($iomaMinor),
            'private' => CollectionService::decimal($privateMinor),
            'total' => CollectionService::decimal($grandTotal),
            'version' => self::hash([$data, $clinic->getRawOriginal(), $sources]),
        ];
    }

    public function preview(array $input): array
    {
        Gate::authorize('create', LiquidacionClinica::class);
        $data = $this->input($input);

        return DB::transaction(function () use ($data) {
            $this->lock();

            return $this->calculate($data);
        }, 3);
    }

    public function register(array $input, string $version, string $token, mixed $confirmed): LiquidacionClinica
    {
        Gate::authorize('create', LiquidacionClinica::class);
        Validator::make(['token' => $token, 'confirmed' => $confirmed], ['token' => 'required|uuid', 'confirmed' => 'accepted'], ['confirmed.accepted' => 'Revisá los ítems y confirmá el pago completo de las comisiones seleccionadas.'])->validate();
        $data = $this->input($input);
        try {
            return DB::transaction(function () use ($data, $version, $token) {
                $this->lock();
                $existing = LiquidacionClinica::where('liq_carga_id', $token)->first();
                if ($existing) {
                    if ($existing->liq_usu_id === Auth::id() && self::hash($existing->liq_contexto['entrada'] ?? []) === self::hash($data)) {
                        return $existing;
                    }
                    throw ValidationException::withMessages(['record' => 'La solicitud ya fue utilizada con otros datos o usuario. Abrí una nueva rendición.']);
                }
                $preview = $this->calculate($data);
                if (! hash_equals($preview['version'], $version)) {
                    throw ValidationException::withMessages(['record' => 'Cambió la selección, los importes o sus antecedentes. Volvé a revisar antes de registrar.']);
                }
                $settlement = LiquidacionClinica::create(['liq_cli_id' => $data['clinic_id'], 'liq_fecha_rendicion' => $data['date'], 'liq_referencia_hoja' => $data['reference'] === '' ? null : $data['reference'],
                    'liq_monto_entregado' => $preview['total'], 'liq_ioma_incluido' => $preview['ioma'], 'liq_particulares_incluido' => $preview['private'], 'liq_observaciones' => $data['notes'] === '' ? null : $data['notes'],
                    'liq_carga_id' => $token, 'liq_usu_id' => Auth::id(), 'liq_contexto' => ['sede' => $preview['clinic'], 'tipo' => 'normal', 'entrada' => $data]]);
                foreach ($preview['rows'] as $row) {
                    $detail = ComisionDetalle::create(['com_liq_id' => $settlement->liq_id, 'com_fac_id' => $row['id'], 'com_pac_id' => $row['patient_id'], 'com_periodo' => $row['period'],
                        'com_monto_esperado' => $row['amount'], 'com_monto_pagado' => $row['amount'], 'com_tipo' => 'normal', 'com_imp_id' => $row['allocation_id'],
                        'com_base_neta' => $row['net_base'], 'com_porcentaje' => $row['percentage'], 'com_contexto' => $row]);
                    app(AuditService::class)->record($detail, 'comision_normal_pagada', null, ['despues' => $row]);
                }
                app(AuditService::class)->record($settlement, 'rendicion_comisiones', null, ['despues' => ['sede' => $preview['clinic'], 'cantidad' => count($preview['rows']), 'subtotal_comisiones' => $preview['items_total'], 'ioma' => $preview['ioma'], 'particulares' => $preview['private'], 'total' => $preview['total']]]);

                return $settlement->fresh();
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            throw ValidationException::withMessages(['record' => 'Una factura o paciente/período ya tiene comisión normal registrada. Revisá las rendiciones existentes.']);
        }
    }

    public function specialInvoicesQuery(int $clinicId): Builder
    {
        Gate::authorize('viewAny', LiquidacionClinica::class);

        return Factura::where('fac_cli_id', $clinicId)
            ->where('fac_tipo', 'FC')
            ->whereNotIn('fac_estado', ['anulada_nc', 'reemplazada'])
            ->whereNull('fac_reemplazada_por_id');
    }

    private function specialInput(array $input): array
    {
        $raw = array_replace(
            ['ioma' => '0.00', 'private' => '0.00'],
            array_intersect_key($input, array_flip(['clinic_id', 'invoice_id', 'type', 'date', 'amount', 'reason', 'reference', 'notes', 'ioma', 'private']))
        );
        foreach (['ioma', 'private'] as $optionalMoney) {
            if ($raw[$optionalMoney] === null || trim((string) $raw[$optionalMoney]) === '') {
                $raw[$optionalMoney] = '0.00';
            }
        }
        $data = Validator::make($raw, [
            'clinic_id' => 'required|integer|exists:clinicas,cli_id',
            'invoice_id' => 'required|integer|exists:facturas,fac_id',
            'type' => 'required|in:anticipada,ajuste_saldo',
            'date' => 'required|date_format:Y-m-d',
            'amount' => 'required|string',
            'ioma' => 'required|string',
            'private' => 'required|string',
            'reason' => 'required|string|min:5|max:2000',
            'reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
        ], [], [
            'clinic_id' => 'clínica',
            'invoice_id' => 'factura',
            'type' => 'tipo de movimiento',
            'date' => 'fecha del movimiento',
            'amount' => 'importe',
            'ioma' => 'IOMA incluido',
            'private' => 'particulares incluidos',
            'reason' => 'motivo',
        ])->validate();

        if ($data['date'] > now(config('consultorio.timezone'))->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Registrá una fecha real, que no sea futura.']);
        }
        foreach (['amount', 'ioma', 'private'] as $moneyField) {
            $canonical = ExactDecimal::canonical((string) $data[$moneyField]);
            if ($canonical === null) {
                throw ValidationException::withMessages([$moneyField => 'Ingresá un importe válido (hasta dos decimales, sin separadores de miles).']);
            }
            $data[$moneyField] = $canonical;
        }
        if ($data['type'] === 'anticipada' && ExactDecimal::minor($data['amount']) === 0) {
            throw ValidationException::withMessages(['amount' => 'Un anticipo requiere un importe positivo.']);
        }
        $data['clinic_id'] = (int) $data['clinic_id'];
        $data['invoice_id'] = (int) $data['invoice_id'];
        $data['reason'] = trim($data['reason']);
        if (mb_strlen($data['reason']) < 5) {
            throw ValidationException::withMessages(['reason' => 'Indicá un motivo explícito de al menos 5 caracteres.']);
        }
        $data['reference'] = trim($data['reference'] ?? '');
        $data['notes'] = trim($data['notes'] ?? '');

        return $data;
    }

    private function calculateSpecial(array $data): array
    {
        $clinic = Clinica::lockForUpdate()->findOrFail($data['clinic_id']);
        $invoice = Factura::lockForUpdate()->findOrFail($data['invoice_id']);
        if ($invoice->fac_cli_id !== $clinic->cli_id) {
            throw ValidationException::withMessages(['invoice_id' => 'La factura seleccionada no pertenece a la clínica indicada.']);
        }
        if ($invoice->fac_tipo !== 'FC' || in_array($invoice->fac_estado, ['anulada_nc', 'reemplazada'], true) || $invoice->fac_reemplazada_por_id) {
            throw ValidationException::withMessages(['invoice_id' => 'Seleccioná una factura vigente, sin anulación por NC ni reemplazo.']);
        }
        if (! preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $invoice->fac_periodo)) {
            throw ValidationException::withMessages(['invoice_id' => 'El período conservado de la factura requiere revisión.']);
        }
        if ($data['date'] < $invoice->fac_fecha_emision->toDateString()) {
            throw ValidationException::withMessages(['date' => 'La fecha no puede ser anterior a la emisión de la factura seleccionada.']);
        }

        $amountMinor = ExactDecimal::minor($data['amount']);
        $iomaMinor = ExactDecimal::minor($data['ioma']);
        $privateMinor = ExactDecimal::minor($data['private']);
        $grandTotal = $amountMinor + $iomaMinor + $privateMinor;
        if ($grandTotal > 999999999999) {
            throw ValidationException::withMessages(['amount' => 'El total supera el importe máximo permitido.']);
        }

        $row = [
            'id' => $invoice->fac_id,
            'invoice' => $invoice->identificacion,
            'patient_id' => $invoice->fac_pac_id,
            'patient' => $invoice->fac_contexto['paciente'] ?? 'Institucional / sin contexto',
            'period' => $invoice->fac_periodo,
            'coverage' => $invoice->fac_contexto['obra_social'] ?? 'Sin contexto histórico',
            'type' => $data['type'],
            'reason' => $data['reason'],
            'amount' => $data['amount'],
        ];

        return [
            'clinic' => $clinic->cli_nombre,
            'type' => $data['type'],
            'row' => $row,
            'ioma' => CollectionService::decimal($iomaMinor),
            'private' => CollectionService::decimal($privateMinor),
            'total' => CollectionService::decimal($grandTotal),
            'version' => self::hash([$data, $clinic->getRawOriginal(), $invoice->getRawOriginal()]),
        ];
    }

    public function previewSpecial(array $input): array
    {
        Gate::authorize('create', LiquidacionClinica::class);
        $data = $this->specialInput($input);

        return DB::transaction(function () use ($data) {
            $this->lock();

            return $this->calculateSpecial($data);
        }, 3);
    }

    public function registerSpecial(array $input, string $version, string $token, mixed $confirmed): LiquidacionClinica
    {
        Gate::authorize('create', LiquidacionClinica::class);
        Validator::make(['token' => $token, 'confirmed' => $confirmed], ['token' => 'required|uuid', 'confirmed' => 'accepted'], ['confirmed.accepted' => 'Revisá los datos y confirmá el registro manual del anticipo o ajuste.'])->validate();
        $data = $this->specialInput($input);

        return DB::transaction(function () use ($data, $version, $token) {
            $this->lock();
            $existing = LiquidacionClinica::where('liq_carga_id', $token)->first();
            if ($existing) {
                if ($existing->liq_usu_id === Auth::id() && self::hash($existing->liq_contexto['entrada'] ?? []) === self::hash($data)) {
                    return $existing;
                }
                throw ValidationException::withMessages(['record' => 'La solicitud ya fue utilizada con otros datos o usuario. Abrí un nuevo formulario.']);
            }
            $preview = $this->calculateSpecial($data);
            if (! hash_equals($preview['version'], $version)) {
                throw ValidationException::withMessages(['record' => 'Cambiaron los datos o sus antecedentes. Volvé a revisar antes de registrar.']);
            }
            $settlement = LiquidacionClinica::create([
                'liq_cli_id' => $data['clinic_id'],
                'liq_fecha_rendicion' => $data['date'],
                'liq_referencia_hoja' => $data['reference'] === '' ? null : $data['reference'],
                'liq_monto_entregado' => $preview['total'],
                'liq_ioma_incluido' => $preview['ioma'],
                'liq_particulares_incluido' => $preview['private'],
                'liq_observaciones' => $data['notes'] === '' ? null : $data['notes'],
                'liq_carga_id' => $token,
                'liq_usu_id' => Auth::id(),
                'liq_contexto' => [
                    'sede' => $preview['clinic'],
                    'tipo' => $data['type'],
                    'motivo' => $data['reason'],
                    'entrada' => $data,
                ],
            ]);
            $row = $preview['row'];
            $detail = ComisionDetalle::create([
                'com_liq_id' => $settlement->liq_id,
                'com_fac_id' => $row['id'],
                'com_pac_id' => $row['patient_id'],
                'com_periodo' => $row['period'],
                'com_monto_esperado' => $row['amount'],
                'com_monto_pagado' => $row['amount'],
                'com_tipo' => $data['type'],
                'com_imp_id' => null,
                'com_base_neta' => null,
                'com_porcentaje' => null,
                'com_contexto' => $row,
            ]);
            app(AuditService::class)->record($detail, $data['type'] === 'anticipada' ? 'comision_anticipada' : 'comision_ajuste_saldo', null, ['despues' => $row]);
            app(AuditService::class)->record($settlement, 'rendicion_comisiones_especial', null, ['despues' => ['sede' => $preview['clinic'], 'tipo' => $data['type'], 'motivo' => $data['reason'], 'importe' => $row['amount'], 'ioma' => $preview['ioma'], 'particulares' => $preview['private'], 'total' => $preview['total']]]);

            return $settlement->fresh();
        }, 3);
    }
}
