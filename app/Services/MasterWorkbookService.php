<?php

namespace App\Services;

use App\Models\CobroBancario;
use App\Models\Factura;
use App\Models\LiquidacionClinica;
use App\Models\ReciboCobro;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MasterWorkbookService
{
    private const ACTIVE_STATES = ['emitida', 'presentada', 'observada', 'aprobada', 'cobrada'];

    private const PENDING_STATES = ['emitida', 'presentada', 'observada', 'aprobada'];

    private const CURRENCY_FORMAT = '"$ "#,##0.00';

    public static function authorize(): void
    {
        foreach ([Factura::class, CobroBancario::class, LiquidacionClinica::class, ReciboCobro::class] as $model) {
            Gate::authorize('viewAny', $model);
        }
    }

    public function snapshot(array $input): array
    {
        self::authorize();
        $filters = array_replace(['from' => '', 'to' => ''], array_intersect_key($input, array_flip(['from', 'to'])));
        $filters = Validator::make($filters, [
            'from' => ['nullable', 'regex:/^[0-9]{4}-(0[1-9]|1[0-2])$/D'],
            'to' => ['nullable', 'regex:/^[0-9]{4}-(0[1-9]|1[0-2])$/D'],
        ], [
            'from.regex' => 'El período desde debe tener el formato AAAA-MM.',
            'to.regex' => 'El período hasta debe tener el formato AAAA-MM.',
        ], ['from' => 'período desde', 'to' => 'período hasta'])->validate();
        $filters = array_map(fn ($value) => trim((string) ($value ?? '')), $filters);
        if ($filters['from'] !== '' && $filters['to'] !== '' && $filters['to'] < $filters['from']) {
            throw ValidationException::withMessages(['to' => 'El período hasta debe ser igual o posterior al período desde.']);
        }

        $dateFrom = $filters['from'] !== '' ? $filters['from'].'-01' : '';
        $dateBefore = $filters['to'] !== '' ? CarbonImmutable::createFromFormat('!Y-m', $filters['to'])->addMonth()->format('Y-m-d') : '';

        return DB::transaction(function () use ($filters, $dateFrom, $dateBefore) {
            $invoices = Factura::with('imputaciones')
                ->where('fac_tipo', 'FC')
                ->whereIn('fac_estado', self::ACTIVE_STATES)
                ->whereNull('fac_reemplazada_por_id')
                ->when($filters['from'] !== '', fn ($q) => $q->where('fac_periodo', '>=', $filters['from']))
                ->when($filters['to'] !== '', fn ($q) => $q->where('fac_periodo', '<=', $filters['to']))
                ->orderByDesc('fac_periodo')
                ->orderBy('fac_id')
                ->get();

            $ambulatory = collect();
            $institutional = collect();
            $totals = array_fill_keys([
                'amb_invoiced', 'amb_collected', 'amb_pending',
                'inst_invoiced', 'inst_collected', 'inst_pending',
                'banks_gross', 'banks_withheld', 'banks_net', 'banks_assigned', 'banks_unassigned',
                'commissions_os', 'commissions_ioma', 'commissions_private', 'commissions_total',
            ], BigInteger::zero());

            foreach ($invoices as $invoice) {
                $gross = ExactDecimal::minor($invoice->fac_importe_bruto);
                $allocated = 0;
                foreach ($invoice->imputaciones as $allocation) {
                    $allocated += ExactDecimal::minor($allocation->imp_monto_asignado);
                }
                $collected = min($gross, $allocated);
                $pending = in_array($invoice->fac_estado, self::PENDING_STATES, true) ? max(0, $gross - $collected) : 0;
                $row = [
                    'period' => $invoice->fac_periodo,
                    'invoice' => $invoice->identificacion,
                    'issued_on' => $invoice->fac_fecha_emision->format('d/m/Y'),
                    'patient' => $invoice->fac_contexto['paciente'] ?? 'Sin contexto',
                    'dni' => (string) ($invoice->fac_contexto['dni'] ?? ''),
                    'coverage' => $invoice->fac_contexto['obra_social'] ?? 'Sin contexto histórico',
                    'clinic' => $invoice->fac_contexto['sede'] ?? 'Sin contexto histórico',
                    'sessions' => (int) $invoice->fac_sesiones,
                    'gross' => CollectionService::decimal($gross),
                    'collected' => CollectionService::decimal($collected),
                    'pending' => CollectionService::decimal($pending),
                    'state' => InvoiceService::STATES[$invoice->fac_estado] ?? $invoice->fac_estado,
                ];

                if ($invoice->fac_es_institucional) {
                    $institutional->push($row);
                    $totals['inst_invoiced'] = $totals['inst_invoiced']->plus($gross);
                    $totals['inst_collected'] = $totals['inst_collected']->plus($collected);
                    $totals['inst_pending'] = $totals['inst_pending']->plus($pending);
                } else {
                    $ambulatory->push($row);
                    $totals['amb_invoiced'] = $totals['amb_invoiced']->plus($gross);
                    $totals['amb_collected'] = $totals['amb_collected']->plus($collected);
                    $totals['amb_pending'] = $totals['amb_pending']->plus($pending);
                }
            }

            $banks = CobroBancario::with('imputaciones.fac')
                ->when($dateFrom !== '', fn ($q) => $q->where('cob_fecha_acreditacion', '>=', $dateFrom))
                ->when($dateBefore !== '', fn ($q) => $q->where('cob_fecha_acreditacion', '<', $dateBefore))
                ->orderByDesc('cob_fecha_acreditacion')
                ->orderByDesc('cob_acreditado_at')
                ->orderByDesc('cob_id')
                ->get()
                ->map(function ($bank) use (&$totals) {
                    $gross = ExactDecimal::minor($bank->cob_importe_bruto_liquidado);
                    $withheld = ExactDecimal::minor($bank->cob_retenciones);
                    $net = ExactDecimal::minor($bank->cob_importe_neto_acreditado);
                    $assigned = 0;
                    foreach ($bank->imputaciones as $allocation) {
                        $assigned += ExactDecimal::minor($allocation->imp_monto_asignado);
                    }
                    $unassigned = $gross - $assigned;
                    $totals['banks_gross'] = $totals['banks_gross']->plus($gross);
                    $totals['banks_withheld'] = $totals['banks_withheld']->plus($withheld);
                    $totals['banks_net'] = $totals['banks_net']->plus($net);
                    $totals['banks_assigned'] = $totals['banks_assigned']->plus($assigned);
                    $totals['banks_unassigned'] = $totals['banks_unassigned']->plus($unassigned);

                    $refs = $bank->imputaciones->sortBy('imp_id')->map(fn ($imp) => $imp->imp_contexto['comprobante'] ?? $imp->fac?->identificacion ?? ('FC #'.$imp->imp_fac_id))->implode(', ');

                    return [
                        'date' => $bank->cob_fecha_acreditacion->format('d/m/Y'),
                        'coverage' => $bank->cob_contexto['obra_social'] ?? 'Sin contexto histórico',
                        'bank' => $bank->cob_banco,
                        'op' => $bank->cob_op_numero,
                        'lot' => (string) ($bank->cob_referencia_lote ?? ''),
                        'gross' => CollectionService::decimal($gross),
                        'withheld' => CollectionService::decimal($withheld),
                        'net' => CollectionService::decimal($net),
                        'assigned' => CollectionService::decimal($assigned),
                        'unassigned' => CollectionService::decimal($unassigned),
                        'invoices' => $refs !== '' ? $refs : 'Sin imputaciones',
                    ];
                });

            $settlements = LiquidacionClinica::with(['cli', 'detalles.fac'])
                ->when($dateFrom !== '', fn ($q) => $q->where('liq_fecha_rendicion', '>=', $dateFrom))
                ->when($dateBefore !== '', fn ($q) => $q->where('liq_fecha_rendicion', '<', $dateBefore))
                ->orderByDesc('liq_fecha_rendicion')
                ->orderByDesc('liq_id')
                ->get()
                ->map(function ($settlement) use (&$totals) {
                    $itemsTotal = 0;
                    $typeLabels = ['normal' => 'Normal', 'anticipada' => 'Anticipada', 'ajuste_saldo' => 'Ajuste'];
                    $parts = [];
                    foreach ($settlement->detalles->sortBy('com_id') as $detail) {
                        $itemsTotal += ExactDecimal::minor($detail->com_monto_pagado);
                        $parts[] = ($detail->fac?->identificacion ?? 'FC #'.$detail->com_fac_id).' ('.($typeLabels[$detail->com_tipo] ?? $detail->com_tipo).')';
                    }
                    $ioma = ExactDecimal::minor($settlement->liq_ioma_incluido);
                    $private = ExactDecimal::minor($settlement->liq_particulares_incluido);
                    $total = ExactDecimal::minor($settlement->liq_monto_entregado);
                    $totals['commissions_os'] = $totals['commissions_os']->plus($itemsTotal);
                    $totals['commissions_ioma'] = $totals['commissions_ioma']->plus($ioma);
                    $totals['commissions_private'] = $totals['commissions_private']->plus($private);
                    $totals['commissions_total'] = $totals['commissions_total']->plus($total);

                    return [
                        'id' => '#'.$settlement->liq_id,
                        'date' => $settlement->liq_fecha_rendicion->format('d/m/Y'),
                        'clinic' => $settlement->liq_contexto['sede'] ?? $settlement->cli->cli_nombre,
                        'reference' => (string) ($settlement->liq_referencia_hoja ?? ''),
                        'items_count' => $settlement->detalles->count(),
                        'os_amount' => CollectionService::decimal($itemsTotal),
                        'ioma' => CollectionService::decimal($ioma),
                        'private' => CollectionService::decimal($private),
                        'total' => CollectionService::decimal($total),
                        'detail' => $parts !== [] ? implode(', ', $parts) : 'Sin comprobantes',
                    ];
                });

            $totals = array_merge(
                array_map(fn ($value) => (string) $value, $totals),
                [
                    'amb_count' => $ambulatory->count(),
                    'inst_count' => $institutional->count(),
                    'banks_count' => $banks->count(),
                    'settlements_count' => $settlements->count(),
                ]
            );

            return compact('filters', 'ambulatory', 'institutional', 'banks', 'settlements', 'totals');
        });
    }

    public function buildSpreadsheet(array $snapshot, \DateTimeInterface $generated): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setCreator('Gestión Fono')
            ->setTitle('Libro Maestro Consolidado')
            ->setSubject('Resumen ejecutivo, ambulatorio, cobros, liquidaciones y ETP institucional');

        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Resumen Ejecutivo');

        $ambSheet = $spreadsheet->createSheet();
        $ambSheet->setTitle('Universo Ambulatorio');
        $ambLastRow = $this->fillTableSheet(
            $ambSheet,
            ['Período', 'Comprobante', 'Emisión', 'Paciente', 'DNI', 'Obra social', 'Sede', 'Importe bruto', 'Cobrado', 'Saldo pendiente', 'Estado'],
            $snapshot['ambulatory']->map(fn ($r, $idx) => [
                ['s', $r['period']],
                ['s', $r['invoice']],
                ['s', $r['issued_on']],
                ['s', $r['patient']],
                ['s', $r['dni']],
                ['s', $r['coverage']],
                ['s', $r['clinic']],
                ['m', $r['gross']],
                ['m', $r['collected']],
                ['f', '=H'.($idx + 2).'-I'.($idx + 2)],
                ['s', $r['state']],
            ])->all(),
            [8, 9, 10]
        );

        $bankSheet = $spreadsheet->createSheet();
        $bankSheet->setTitle('Cobros y Lotes');
        $bankLastRow = $this->fillTableSheet(
            $bankSheet,
            ['Fecha acreditación', 'Obra social', 'Banco', 'OP', 'Lote', 'Bruto liquidado', 'Retenciones', 'Neto acreditado', 'Bruto imputado', 'Sin asignar', 'FC imputadas'],
            $snapshot['banks']->map(fn ($r, $idx) => [
                ['s', $r['date']],
                ['s', $r['coverage']],
                ['s', $r['bank']],
                ['s', $r['op']],
                ['s', $r['lot']],
                ['m', $r['gross']],
                ['m', $r['withheld']],
                ['m', $r['net']],
                ['m', $r['assigned']],
                ['f', '=F'.($idx + 2).'-I'.($idx + 2)],
                ['s', $r['invoices']],
            ])->all(),
            [6, 7, 8, 9, 10]
        );

        $settlementSheet = $spreadsheet->createSheet();
        $settlementSheet->setTitle('Liquidaciones Clinicas');
        $settlementLastRow = $this->fillTableSheet(
            $settlementSheet,
            ['Rendición', 'Fecha', 'Clínica', 'Referencia hoja', 'Ítems', 'Comisiones OS', 'IOMA', 'Particulares', 'Total entregado', 'Comprobantes'],
            $snapshot['settlements']->map(fn ($r, $idx) => [
                ['s', $r['id']],
                ['s', $r['date']],
                ['s', $r['clinic']],
                ['s', $r['reference']],
                ['n', $r['items_count']],
                ['m', $r['os_amount']],
                ['m', $r['ioma']],
                ['m', $r['private']],
                ['f', '=F'.($idx + 2).'+G'.($idx + 2).'+H'.($idx + 2)],
                ['s', $r['detail']],
            ])->all(),
            [6, 7, 8, 9]
        );

        $instSheet = $spreadsheet->createSheet();
        $instSheet->setTitle('ETP Institucional');
        $instLastRow = $this->fillTableSheet(
            $instSheet,
            ['Período', 'Comprobante', 'Emisión', 'Sede', 'Obra social', 'Sesiones', 'Importe bruto', 'Cobrado', 'Saldo pendiente', 'Estado'],
            $snapshot['institutional']->map(fn ($r, $idx) => [
                ['s', $r['period']],
                ['s', $r['invoice']],
                ['s', $r['issued_on']],
                ['s', $r['clinic']],
                ['s', $r['coverage']],
                ['n', $r['sessions']],
                ['m', $r['gross']],
                ['m', $r['collected']],
                ['f', '=G'.($idx + 2).'-H'.($idx + 2)],
                ['s', $r['state']],
            ])->all(),
            [7, 8, 9]
        );

        $this->fillSummarySheet($summarySheet, $snapshot, $generated, $ambLastRow, $bankLastRow, $settlementLastRow, $instLastRow);
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function fillSummarySheet(Worksheet $sheet, array $snapshot, \DateTimeInterface $generated, int $ambLastRow, int $bankLastRow, int $settlementLastRow, int $instLastRow): void
    {
        $sheet->setCellValueExplicit('A1', 'Gestión Fono · Libro Maestro Consolidado', DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValueExplicit('A2', 'Generado: '.$generated->format('d/m/Y H:i').' · Períodos: '.($snapshot['filters']['from'] ?: 'Inicio').' a '.($snapshot['filters']['to'] ?: 'Actual'), DataType::TYPE_STRING);

        $sheet->setCellValueExplicit('A4', 'Indicador KPI', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B4', 'Importe', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C4', 'Origen', DataType::TYPE_STRING);
        $this->styleHeaderRow($sheet, 4, 3);

        $sum = static fn (string $sheetName, string $col, int $lastRow): string => $lastRow >= 2 ? "=SUM('{$sheetName}'!{$col}2:{$col}{$lastRow})" : '0';

        $kpis = [
            ['Facturado ambulatorio vigente', $sum('Universo Ambulatorio', 'H', $ambLastRow), 'Universo Ambulatorio'],
            ['Cobrado ambulatorio', $sum('Universo Ambulatorio', 'I', $ambLastRow), 'Universo Ambulatorio'],
            ['Cartera pendiente ambulatoria', $sum('Universo Ambulatorio', 'J', $ambLastRow), 'Universo Ambulatorio'],
            ['Facturado ETP institucional vigente', $sum('ETP Institucional', 'G', $instLastRow), 'ETP Institucional'],
            ['Cobrado ETP institucional', $sum('ETP Institucional', 'H', $instLastRow), 'ETP Institucional'],
            ['Cartera pendiente ETP institucional', $sum('ETP Institucional', 'I', $instLastRow), 'ETP Institucional'],
            ['Total facturado vigente (Amb. + ETP)', '=B5+B8', 'Resumen Ejecutivo'],
            ['Total cobrado vigente (Amb. + ETP)', '=B6+B9', 'Resumen Ejecutivo'],
            ['Cartera pendiente total', '=B7+B10', 'Resumen Ejecutivo'],
            ['Cobros bancarios bruto liquidado', $sum('Cobros y Lotes', 'F', $bankLastRow), 'Cobros y Lotes'],
            ['Retenciones bancarias sufridas', $sum('Cobros y Lotes', 'G', $bankLastRow), 'Cobros y Lotes'],
            ['Cobros bancarios neto acreditado', $sum('Cobros y Lotes', 'H', $bankLastRow), 'Cobros y Lotes'],
            ['Fondos bancarios sin asignar', $sum('Cobros y Lotes', 'J', $bankLastRow), 'Cobros y Lotes'],
            ['Comisiones OS pagadas a clínicas', $sum('Liquidaciones Clinicas', 'F', $settlementLastRow), 'Liquidaciones Clinicas'],
            ['IOMA incluido en rendiciones', $sum('Liquidaciones Clinicas', 'G', $settlementLastRow), 'Liquidaciones Clinicas'],
            ['Particulares incluidos en rendiciones', $sum('Liquidaciones Clinicas', 'H', $settlementLastRow), 'Liquidaciones Clinicas'],
            ['Total entregado en rendiciones', $sum('Liquidaciones Clinicas', 'I', $settlementLastRow), 'Liquidaciones Clinicas'],
        ];

        $row = 5;
        foreach ($kpis as [$label, $formulaOrZero, $origin]) {
            $sheet->setCellValueExplicit('A'.$row, $label, DataType::TYPE_STRING);
            if (is_string($formulaOrZero) && str_starts_with($formulaOrZero, '=')) {
                $sheet->setCellValue('B'.$row, $formulaOrZero);
            } else {
                $sheet->setCellValueExplicit('B'.$row, 0, DataType::TYPE_NUMERIC);
            }
            $sheet->getStyle('B'.$row)->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            $sheet->setCellValueExplicit('C'.$row, $origin, DataType::TYPE_STRING);
            $row++;
        }

        $sheet->getStyle('A11:C13')->getFont()->setBold(true);
        $sheet->getStyle('A21:C21')->getFont()->setBold(true);
        $sheet->getColumnDimension('A')->setWidth(40);
        $sheet->getColumnDimension('B')->setWidth(20);
        $sheet->getColumnDimension('C')->setWidth(24);
    }

    private function fillTableSheet(Worksheet $sheet, array $headers, array $rows, array $currencyColumns): int
    {
        $colCount = count($headers);
        foreach ($headers as $idx => $title) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValueExplicit($col.'1', $title, DataType::TYPE_STRING);
        }
        $this->styleHeaderRow($sheet, 1, $colCount);

        $rowIndex = 2;
        foreach ($rows as $cells) {
            foreach ($cells as $idx => [$type, $value]) {
                $col = Coordinate::stringFromColumnIndex($idx + 1);
                $coord = $col.$rowIndex;
                if ($type === 'm') {
                    $sheet->setCellValueExplicit($coord, $value, DataType::TYPE_NUMERIC);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
                } elseif ($type === 'n') {
                    $sheet->setCellValueExplicit($coord, $value, DataType::TYPE_NUMERIC);
                } elseif ($type === 'f') {
                    $sheet->setCellValue($coord, $value);
                    if (in_array($idx + 1, $currencyColumns, true)) {
                        $sheet->getStyle($coord)->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
                    }
                } else {
                    $sheet->setCellValueExplicit($coord, (string) $value, DataType::TYPE_STRING);
                }
            }
            $rowIndex++;
        }

        $lastDataRow = $rowIndex - 1;
        if ($lastDataRow >= 2) {
            $totalRow = $rowIndex;
            $sheet->setCellValueExplicit('A'.$totalRow, 'Totales', DataType::TYPE_STRING);
            foreach ($currencyColumns as $colIndex) {
                $col = Coordinate::stringFromColumnIndex($colIndex);
                $sheet->setCellValue($col.$totalRow, "=SUM({$col}2:{$col}{$lastDataRow})");
                $sheet->getStyle($col.$totalRow)->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            }
            $lastCol = Coordinate::stringFromColumnIndex($colCount);
            $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->getFont()->setBold(true);
            $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFEAF0F4');
        }

        for ($i = 1; $i <= $colCount; $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        return $lastDataRow;
    }

    private function styleHeaderRow(Worksheet $sheet, int $row, int $colCount): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $style = $sheet->getStyle("A{$row}:{$lastCol}{$row}");
        $style->getFont()->setBold(true)->getColor()->setARGB('FF1E293B');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE2E8F0');
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }
}
