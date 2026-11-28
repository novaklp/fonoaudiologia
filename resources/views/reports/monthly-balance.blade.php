<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Balanza mensual</title><style>
@page { size:A4 landscape; margin:68pt 26pt 42pt; }
body { font-family:"DejaVu Sans",sans-serif; font-size:8pt; color:#263445; line-height:1.35; }
header { position:fixed; top:-49pt; left:0; right:0; height:39pt; border-bottom:1pt solid #dce2e8; }
h1 { font-size:15pt; margin:0 0 3pt; }
.meta,small { font-size:7pt; color:#59677a; }
.summary { background:#eff4f7; padding:9pt; margin-bottom:10pt; }
table { width:100%; table-layout:fixed; border-collapse:collapse; }
thead { display:table-header-group; }
tr { page-break-inside:avoid; }
th,td { border-bottom:.5pt solid #dce2e8; padding:5pt; vertical-align:top; word-break:break-word; overflow-wrap:break-word; }
th { font-size:7pt; text-align:left; background:#eef2f6; }
tfoot td { background:#eaf0f4; font-weight:bold; border-top:1pt solid #94a3b8; }
.money { text-align:right; white-space:nowrap; }
</style></head><body>
<header><h1>Balanza mensual — Cobrado vs. En Auditoría + ETP Institucional</h1><p class="meta">Gestión Fono · Generado {{ $generated->format('d/m/Y H:i') }} · Horario del consultorio</p></header>
<p class="meta">Períodos desde {{ $snapshot['filters']['from'] ?: 'Sin límite' }} hasta {{ $snapshot['filters']['to'] ?: 'Sin límite' }} · Cobertura: {!! App\Services\PortfolioService::pdfText($snapshot['filterLabels']['coverage'],45) !!} · Clínica: {!! App\Services\PortfolioService::pdfText($snapshot['filterLabels']['clinic'],45) !!}</p>
<div class="summary"><strong>Facturado vigente $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['total_invoiced']) }} ({{ $snapshot['totals']['total_count'] }} FC en {{ $snapshot['totals']['periods_count'] }} {{ $snapshot['totals']['periods_count'] === 1 ? 'período' : 'períodos' }})</strong><br>Cobrado total $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['total_collected']) }} · En auditoría / pendiente $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['total_pending']) }}@if($snapshot['totals']['observed_count']) ({{ $snapshot['totals']['observed_count'] }} observadas)@endif<br>Ambulatorio: Cobrado $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['amb_collected']) }} · Pendiente $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['amb_pending']) }} · ETP Institucional: Cobrado $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['inst_collected']) }} · Pendiente $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['inst_pending']) }}</div>
<p class="meta">Valores expresados en importes brutos de facturas FC vigentes (excluye NC, anuladas por NC y reemplazadas). Los netos transferidos, retenciones y fondos sin asignar corresponden al Reporte de cobros.</p>
@if($snapshot['rows']->isEmpty())<p>Sin comprobantes vigentes para estos filtros.</p>@else
<table><colgroup><col style="width:14%"><col style="width:12%"><col style="width:12%"><col style="width:12%"><col style="width:12%"><col style="width:13%"><col style="width:13%"><col style="width:12%"></colgroup><thead><tr><th>Período / FC</th><th class="money">Amb. cobrado</th><th class="money">Amb. en aud.</th><th class="money">Inst. cobrado</th><th class="money">Inst. en aud.</th><th class="money">Total cobrado</th><th class="money">Total en aud.</th><th class="money">Total período</th></tr></thead><tbody>
@foreach($snapshot['rows'] as $row)
<tr>
<td><strong>{{ $row['period'] }}</strong><br><small>{{ $row['amb_count'] }} amb. · {{ $row['inst_count'] }} inst.@if($row['observed_count']) · {{ $row['observed_count'] }} obs.@endif</small></td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($row['amb_collected']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($row['amb_pending']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($row['inst_collected']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($row['inst_pending']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($row['total_collected']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($row['total_pending']) }}</td>
<td class="money"><strong>$ {{ App\Services\PortfolioService::displayCents($row['total_invoiced']) }}</strong></td>
</tr>
@endforeach
</tbody><tfoot>
<tr>
<td>Totales ({{ $snapshot['totals']['periods_count'] }})</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['amb_collected']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['amb_pending']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['inst_collected']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['inst_pending']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['total_collected']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['total_pending']) }}</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['total_invoiced']) }}</td>
</tr>
</tfoot></table>@endif
</body></html>