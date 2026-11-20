<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Cartera pendiente de cobro</title><style>
@page { size:A4 landscape; margin:68pt 26pt 42pt; }
body { font-family:"DejaVu Sans",sans-serif; font-size:8pt; color:#263445; line-height:1.35; }
header { position:fixed; top:-49pt; left:0; right:0; height:39pt; border-bottom:1pt solid #dce2e8; }
h1 { font-size:15pt; margin:0 0 3pt; font-weight:700; }
.meta { font-size:7pt; color:#59677a; margin:0 0 6pt; }
.summary { background:#eff4f7; padding:9pt; margin-bottom:10pt; }
table { width:100%; table-layout:fixed; border-collapse:collapse; }
thead { display:table-header-group; }
tr { page-break-inside:avoid; }
th,td { border-bottom:.5pt solid #dce2e8; padding:6pt 5pt; vertical-align:top; word-break:break-word; overflow-wrap:break-word; }
th { font-size:7pt; text-align:left; background:#eef2f6; color:#364457; }
.group { page-break-after:avoid; }
.group td { background:#eaf0f4; font-size:9pt; font-weight:bold; padding:8pt 5pt; }
.subtotal td { font-weight:bold; background:#f6f8fa; border-top:.6pt solid #cbd5df; }
.money { text-align:right; white-space:nowrap; }
small { font-size:7pt; color:#59677a; }
a { color:#244bb5; text-decoration:none; }
.badge { display:inline; font-size:6.5pt; color:#a21d27; background:#fee4e7; }
.empty { padding:18pt; border:1pt solid #dce2e8; }
</style></head><body>
<header><h1>Cartera pendiente de cobro</h1><p class="meta">Gestión Fono · Generado {{ $generated->format('d/m/Y H:i') }} · Horario del consultorio</p></header>
<p class="meta">Período: {{ $snapshot['filters']['period'] ?: 'Todos' }} · Búsqueda: {!! App\Services\PortfolioService::pdfText($snapshot['filters']['search'] ?: 'Sin filtro', 80) !!} · Paciente: {!! App\Services\PortfolioService::pdfText($snapshot['filterLabels']['patient'], 80) !!} · Obra social: {!! App\Services\PortfolioService::pdfText($snapshot['filterLabels']['coverage'], 80) !!}</p>
<div class="summary"><strong>{{ $snapshot['totals']['count'] }} facturas pendientes · Saldo $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['balance']) }}</strong><br>Facturado $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['amount']) }} · Cobrado aplicado $ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['paid']) }}<br><small>Datos históricos de los comprobantes; portal/email corresponden al catálogo actual. Saldo según imputaciones; incluye institucionales cuando corresponda a los filtros.</small></div>
@if($snapshot['rows']->isEmpty())<p class="empty">Sin facturas exigibles pendientes para los filtros seleccionados.</p>@else
<table><colgroup><col style="width:17%"><col style="width:22%"><col style="width:8%"><col style="width:15%"><col style="width:12%"><col style="width:12%"><col style="width:14%"></colgroup><thead><tr><th style="width:17%">Comprobante / período</th><th style="width:22%">Cobertura / sede</th><th style="width:8%">Estado</th><th style="width:15%">Contacto actual</th><th class="money" style="width:12%">Facturado</th><th class="money" style="width:12%">Cobrado</th><th class="money" style="width:14%">Saldo</th></tr></thead><tbody>
@foreach($snapshot['groups'] as $group)
<tr class="group"><td colspan="7">{!! App\Services\PortfolioService::pdfText($group['name'], 70) !!}@if($group['dni']) · DNI {{ $group['dni'] }}@endif</td></tr>
@foreach($group['rows'] as $row)<tr><td>{!! App\Services\PortfolioService::pdfText($row['identification']) !!}<br><small>{{ $row['period'] }}</small>@if($row['gap'])<br><span class="badge">SALTO — Mes post. cobrado</span>@endif</td><td>{!! App\Services\PortfolioService::pdfText($row['coverage']) !!}<br><small>{!! App\Services\PortfolioService::pdfText($row['clinic']) !!}</small></td><td>{!! App\Services\PortfolioService::pdfText($row['status']) !!}</td><td>@if($row['portal'])<a href="{{ $row['portal'] }}">Portal de facturación</a>@endif @if($row['email'])<br><a href="mailto:{{ $row['email'] }}">{!! App\Services\PortfolioService::pdfText($row['email'], 12) !!}</a>@endif @if(!$row['portal']&&!$row['email'])<small>Sin contacto registrado</small>@endif</td><td class="money">$ {{ App\Services\PortfolioService::displayCents($row['amount']) }}</td><td class="money">$ {{ App\Services\PortfolioService::displayCents($row['paid']) }}</td><td class="money"><strong>$ {{ App\Services\PortfolioService::displayCents($row['balance']) }}</strong></td></tr>@endforeach
<tr class="subtotal"><td colspan="6">Subtotal de saldo · {!! App\Services\PortfolioService::pdfText($group['name'], 70) !!}</td><td class="money">$ {{ App\Services\PortfolioService::displayCents($group['balance']) }}</td></tr>
@endforeach
<tr class="subtotal"><td colspan="6">Total pendiente</td><td class="money">$ {{ App\Services\PortfolioService::displayCents($snapshot['totals']['balance']) }}</td></tr>
</tbody></table>@endif
<p class="meta">No incluye notas de crédito, anuladas, reemplazadas, cobradas ni saldos cero. No modifica datos ni considera como pago los fondos sin imputar.</p>
</body></html>
