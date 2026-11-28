<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Cobros, comisiones y recibos</title><style>
@page { size:A4 landscape; margin:68pt 26pt 42pt; }
body { font-family:"DejaVu Sans",sans-serif; font-size:8pt; color:#263445; line-height:1.35; }
header { position:fixed; top:-49pt; left:0; right:0; height:39pt; border-bottom:1pt solid #dce2e8; }
h1 { font-size:15pt; margin:0 0 3pt; }
.meta,small { font-size:7pt; color:#59677a; }
.summary { background:#eff4f7; padding:9pt; margin-bottom:10pt; }
table { width:100%; table-layout:fixed; border-collapse:collapse; }
thead { display:table-header-group; }
tr { page-break-inside:avoid; }
th,td { border-bottom:.5pt solid #dce2e8; padding:6pt 5pt; vertical-align:top; word-break:break-word; overflow-wrap:break-word; }
th { font-size:7pt; text-align:left; background:#eef2f6; }
.group { page-break-after:avoid; }
.group td { background:#eaf0f4; padding:8pt 5pt; }
.money { text-align:right; white-space:nowrap; }
.commission { margin-bottom:5pt; }
</style></head><body>
<header><h1>Cobros, comisiones y recibos</h1><p class="meta">Gestión Fono · Generado {{ $generated->format('d/m/Y H:i') }} · Horario del consultorio</p></header>
<p class="meta">Acreditaciones desde {{ $snapshot['filters']['from'] ?: 'Sin límite' }} hasta {{ $snapshot['filters']['to'] ?: 'Sin límite' }} · Cobertura: {!! App\Services\PortfolioService::pdfText($snapshot['coverageLabel'],70) !!}</p>
<div class="summary"><strong>{{ $snapshot['totals']['count'] }} {{ (int) $snapshot['totals']['count'] === 1 ? 'acreditación' : 'acreditaciones' }} · Neto acreditado $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['net']) }}</strong><br>Bruto $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['gross']) }} · Retenciones $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['withheld']) }} · Bruto imputado $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['assigned']) }} · Bruto sin asignar $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['unassigned']) }}<br>Comisiones normales pagadas de las FC vinculadas (registros únicos): $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['commission']) }}</div>
<p class="meta">Filtro por fecha de acreditación, no de comisión. No se distribuye neto/retenciones por FC ni se cuantifica comisión pendiente sin acuerdo. Historia contable conservada, incluidos movimientos anteriores; no es un balance de caja.</p>
@if($snapshot['groups']->isEmpty())<p>Sin acreditaciones para estos filtros.</p>@else
<table><colgroup><col style="width:28%"><col style="width:12%"><col style="width:36%"><col style="width:24%"></colgroup><thead><tr><th style="width:28%">Factura / paciente / período</th><th style="width:12%" class="money">Imputado</th><th style="width:36%">Comisiones de esta factura</th><th style="width:24%">Recibo de cobro</th></tr></thead><tbody>
@foreach($snapshot['groups'] as $group)
<tr class="group"><td colspan="4"><strong>{{ $group['date'] }} · {!! App\Services\PortfolioService::pdfText($group['coverage'],55) !!}</strong><br>{!! App\Services\PortfolioService::pdfText($group['bank'],40) !!} · OP {!! App\Services\PortfolioService::pdfText($group['op'],40) !!}@if(filled($group['lot'])) · Lote {!! App\Services\PortfolioService::pdfText($group['lot'],40) !!}@endif<br>Bruto $ {{ App\Services\PortfolioService::displayCents($group['amounts']['gross']) }} · Retenciones $ {{ App\Services\PortfolioService::displayCents($group['amounts']['withheld']) }} · Neto $ {{ App\Services\PortfolioService::displayCents($group['amounts']['net']) }} · Bruto sin asignar $ {{ App\Services\PortfolioService::displayCents($group['amounts']['unassigned']) }}</td></tr>
@forelse($group['rows'] as $row)<tr><td>{!! App\Services\PortfolioService::pdfText($row['invoice']) !!}<br>{!! App\Services\PortfolioService::pdfText($row['patient'],30) !!}<br><small>{{ $row['period'] }} · {!! App\Services\PortfolioService::pdfText($row['clinic'],30) !!} · {{ $row['invoice_state'] }}</small></td><td class="money">$ {{ App\Services\PortfolioService::displayCents($row['assigned']) }}</td><td>@foreach($row['commissions'] as $commission)<div class="commission"><strong>{{ $commission['type'] }} registrada · $ {{ App\Services\PortfolioService::displayCents($commission['paid']) }}</strong><br>@if($commission['base']!==null)Base $ {{ App\Services\ExactDecimal::display($commission['base']) }} · {{ $commission['percentage'] }} % histórico<br>@endif<small>Rendición #{{ $commission['settlement_id'] }} · {{ $commission['date'] }}<br>{{ $commission['allocation_match']?'Vinculada a esta imputación':'Por factura; sin atribución a esta imputación' }}</small></div>@endforeach @if(!$row['has_normal'])<small>Sin comisión normal registrada en esta FC; importe por determinar.</small>@endif</td><td>{{ $row['receipt_state'] }}@if($row['receipt_id'])<br><small>Tarea #{{ $row['receipt_id'] }}</small>@endif</td></tr>
@empty<tr><td colspan="4">Sin facturas imputadas; fondos sin asignar.</td></tr>@endforelse
@endforeach
</tbody></table>@endif
</body></html>
