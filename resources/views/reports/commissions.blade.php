<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Auditoría de comisiones por clínica</title><style>
@page { size:A4 landscape; margin:68pt 26pt 42pt; }
body { font-family:"DejaVu Sans",sans-serif; font-size:8pt; color:#263445; line-height:1.35; }
header { position:fixed; top:-49pt; left:0; right:0; height:39pt; border-bottom:1pt solid #dce2e8; }
h1 { font-size:15pt; margin:0 0 3pt; }
h2 { font-size:10.5pt; margin:12pt 0 4pt; padding:5pt 6pt; background:#eaf0f4; page-break-after:avoid; }
h3 { font-size:8.5pt; margin:7pt 0 3pt; color:#334155; page-break-after:avoid; }
.meta,small { font-size:7pt; color:#59677a; }
.summary { background:#eff4f7; padding:9pt; margin-bottom:9pt; }
table { width:100%; table-layout:fixed; border-collapse:collapse; margin-bottom:6pt; }
thead { display:table-header-group; }
tr { page-break-inside:avoid; }
th,td { border-bottom:.5pt solid #dce2e8; padding:5pt; vertical-align:top; word-break:break-word; overflow-wrap:break-word; }
th { font-size:7pt; text-align:left; background:#eef2f6; }
.money { text-align:right; white-space:nowrap; }
.item { margin-bottom:4pt; }
</style></head><body>
<header><h1>Auditoría de comisiones por clínica — Pagado vs. Pendiente</h1><p class="meta">Gestión Fono · Generado {{ $generated->format('d/m/Y H:i') }} · Horario del consultorio</p></header>
<p class="meta">Clínica: {!! App\Services\PortfolioService::pdfText($snapshot['clinicLabel'],60) !!} · Rendiciones desde {{ $snapshot['filters']['from'] ?: 'Sin límite' }} hasta {{ $snapshot['filters']['to'] ?: 'Sin límite' }}</p>
<div class="summary"><strong>{{ $snapshot['totals']['clinics_count'] }} {{ $snapshot['totals']['clinics_count'] === 1 ? 'clínica' : 'clínicas' }} · {{ $snapshot['totals']['settlements_count'] }} {{ $snapshot['totals']['settlements_count'] === 1 ? 'rendición pagada' : 'rendiciones pagadas' }} · Total pagado $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['paid_total']) }}</strong><br>{{ $snapshot['totals']['pending_count'] }} {{ $snapshot['totals']['pending_count'] === 1 ? 'FC cobrada pendiente' : 'FC cobradas pendientes' }} (Bruto facturado $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['pending_gross']) }})@if($snapshot['totals']['pending_with_issue']) · {{ $snapshot['totals']['pending_with_issue'] }} para revisar @endif</div>
<p class="meta">El rango de fechas filtra las rendiciones pagadas; las FC pendientes muestran la situación actual pendiente. No se prorratean retenciones ni se estima pasivo exigible: el neto por FC y el importe final se determinan manualmente.</p>
@if($snapshot['groups']->isEmpty())<p>Sin movimientos ni pendientes de comisiones para estos filtros.</p>@else
@foreach($snapshot['groups'] as $group)
<h2>{!! App\Services\PortfolioService::pdfText($group['name'],45) !!} · Catálogo actual {{ $group['catalog_percentage'] }} % · Pagado $ {{ App\Services\PortfolioService::displayCents($group['paid_total']) }} · {{ $group['pending_count'] }} pendientes (Bruto $ {{ App\Services\PortfolioService::displayCents($group['pending_gross']) }})</h2>
<h3>Pagado — Rendiciones registradas ({{ $group['settlements_count'] }})</h3>
@if($group['settlements']->isEmpty())
<p class="meta">Sin rendiciones registradas para los filtros seleccionados.</p>
@else
<table><colgroup><col style="width:24%"><col style="width:16%"><col style="width:60%"></colgroup><thead><tr><th>Rendición / fecha</th><th class="money">Total entregado</th><th>Comprobantes incluidos</th></tr></thead><tbody>
@foreach($group['settlements'] as $settlement)
<tr>
<td><strong>Rendición #{{ $settlement['id'] }}</strong> · {{ $settlement['date'] }}@if(filled($settlement['reference']))<br><small>Hoja: {!! App\Services\PortfolioService::pdfText($settlement['reference'],32) !!}</small>@endif @if($settlement['clinic_snapshot'])<br><small>Sede: {!! App\Services\PortfolioService::pdfText($settlement['clinic_snapshot'],32) !!}</small>@endif</td>
<td class="money"><strong>$ {{ App\Services\PortfolioService::displayCents($settlement['paid']) }}</strong>@if($settlement['ioma'])<br><small>IOMA $ {{ App\Services\PortfolioService::displayCents($settlement['ioma']) }}</small>@endif @if($settlement['private'])<br><small>Part. $ {{ App\Services\PortfolioService::displayCents($settlement['private']) }}</small>@endif</td>
<td>@forelse($settlement['items'] as $item)<div class="item"><strong>{{ $item['invoice'] }} · {{ $item['type'] }} · $ {{ App\Services\PortfolioService::displayCents($item['paid']) }}</strong><br><small>{!! App\Services\PortfolioService::pdfText($item['patient'],32) !!} · {{ $item['period'] }}@if($item['base']!==null) · Base $ {{ App\Services\ExactDecimal::display($item['base']) }} ({{ $item['percentage'] }} % hist.)@endif</small></div>@empty<small>Sin ítems de factura detallados.</small>@endforelse</td>
</tr>
@endforeach
</tbody></table>
@endif
<h3>Pendiente — FC cobradas sin comisión normal ({{ $group['pending_count'] }})</h3>
@if($group['pending']->isEmpty())
<p class="meta">No hay facturas cobradas pendientes de comisión normal en esta clínica.</p>
@else
<table><colgroup><col style="width:34%"><col style="width:22%"><col style="width:14%"><col style="width:30%"></colgroup><thead><tr><th>Factura / paciente / período</th><th>Acreditación</th><th class="money">Bruto FC</th><th>Contexto y situación</th></tr></thead><tbody>
@foreach($group['pending'] as $row)
<tr>
<td><strong>{{ $row['invoice'] }}</strong><br>{!! App\Services\PortfolioService::pdfText($row['patient'],28) !!}<br><small>{{ $row['period'] }} · {!! App\Services\PortfolioService::pdfText($row['coverage'],28) !!}</small></td>
<td>@if($row['bank_id'])OP {!! App\Services\PortfolioService::pdfText($row['op'],24) !!}<br><small>{{ $row['accredited_on'] }}</small>@else<small>Revisar imputación</small>@endif</td>
<td class="money">$ {{ App\Services\PortfolioService::displayCents($row['gross']) }}</td>
<td>@if($row['percentage']!==null){{ $row['percentage'] }} % histórico @else Sin % histórico @endif<br><small>{!! App\Services\PortfolioService::pdfText($row['issue'] ?? 'Lista para rendir; importe final por determinar.',36) !!}</small></td>
</tr>
@endforeach
</tbody></table>
@endif
@endforeach
@endif
</body></html>