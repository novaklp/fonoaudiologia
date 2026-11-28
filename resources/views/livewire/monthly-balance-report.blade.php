<div>
<div class="page-heading"><div><span class="section-kicker">REPORTES</span><h1>Balanza mensual</h1><p class="muted">Facturación vigente por período prestacional: cobrado frente a en auditoría o pendiente, separado entre ambulatorio y ETP institucional.</p></div>@if($valid)<a class="btn btn-outline-secondary" href="{{ route('balance-report.pdf',$filters) }}">Descargar PDF</a>@endif</div>
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
<section class="card panel mb-3"><div class="card-header table-toolbar document-toolbar">
<label class="filter-label"><span class="filter-caption">Período desde</span><input class="form-control" type="month" wire:model.live="from" aria-label="Período desde"></label>
<label class="filter-label"><span class="filter-caption">Período hasta</span><input class="form-control" type="month" wire:model.live="to" aria-label="Período hasta"></label>
<label class="filter-label"><span class="filter-caption">Obra social</span><select class="form-select" wire:model.live="coverage" aria-label="Obra social de la balanza"><option value="">Todas</option>@foreach($coverages as $item)<option value="{{ $item->os_id }}">{{ $item->os_nombre }}</option>@endforeach</select></label>
<label class="filter-label"><span class="filter-caption">Clínica</span><select class="form-select" wire:model.live="clinic" aria-label="Clínica de la balanza"><option value="">Todas</option>@foreach($clinics as $item)<option value="{{ $item->cli_id }}">{{ $item->cli_nombre }}</option>@endforeach</select></label>
</div>@if($from!==''||$to!==''||$coverage!==''||$clinic!=='')<div class="document-filter-note"><span class="muted">Los totales y el PDF incluyen todos los períodos filtrados.</span><button class="btn btn-link text-button" wire:click="clearFilters">Limpiar filtros</button></div>@endif</section>
<section class="stat-grid financial-summary" aria-label="Totales de balanza mensual">
<article class="card stat"><span>Facturado vigente</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['total_invoiced']) }}</strong><small>{{ $totals['total_count'] }} {{ $totals['total_count'] === 1 ? 'factura' : 'facturas' }} en {{ $totals['periods_count'] }} {{ $totals['periods_count'] === 1 ? 'período' : 'períodos' }}</small></article>
<article class="card stat"><span>Cobrado total</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['total_collected']) }}</strong><small>{{ $totals['collected_count'] }} {{ $totals['collected_count'] === 1 ? 'comprobante cancelado' : 'comprobantes cancelados' }}</small></article>
<article class="card stat"><span>En auditoría / pendiente</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['total_pending']) }}</strong><small>{{ $totals['pending_count'] }} {{ $totals['pending_count'] === 1 ? 'comprobante exigible' : 'comprobantes exigibles' }}@if($totals['observed_count']) · {{ $totals['observed_count'] }} observadas @endif</small></article>
<article class="card stat"><span>Ambulatorio (cobrado / pendiente)</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['amb_total']) }}</strong><small>Cobrado $ {{ App\Services\PortfolioService::displayCents($totals['amb_collected']) }} · Pend. $ {{ App\Services\PortfolioService::displayCents($totals['amb_pending']) }}</small></article>
<article class="card stat"><span>ETP Institucional (cobrado / pendiente)</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['inst_total']) }}</strong><small>Cobrado $ {{ App\Services\PortfolioService::displayCents($totals['inst_collected']) }} · Pend. $ {{ App\Services\PortfolioService::displayCents($totals['inst_pending']) }}</small></article>
</section>
<div class="notice mb-3"><p>Importes brutos de facturas FC vigentes por período prestacional (excluye NC, anuladas por NC y reemplazadas). Los fondos bancarios sin asignar, retenciones de lotes y comisiones se consultan en el <a href="{{ route('collection-report') }}">Reporte de cobros</a>.</p></div>
<p class="muted" wire:loading>Actualizando balanza…</p>
@if($rows->isEmpty())
<div class="card empty-state"><h2>{{ $valid ? 'Sin comprobantes para estos filtros' : 'Revisá los filtros indicados' }}</h2><p>La balanza no modifica facturas, cobros ni estados.</p></div>
@else
<section class="card panel"><div class="card-header panel-heading"><h2>Detalle por período prestacional</h2><span class="badge">{{ $totals['periods_count'] }} {{ $totals['periods_count'] === 1 ? 'período' : 'períodos' }}</span></div>
<div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Balanza mensual por período"><table class="table table-vcenter"><thead><tr><th>Período</th><th>Ambulatorio</th><th>ETP Institucional</th><th>Total período</th><th>Acción</th></tr></thead><tbody>
@foreach($rows as $row)
<tr>
<td data-label="Período"><span class="cell-stack"><strong>{{ $row['period'] }}</strong><small>{{ $row['total_count'] }} FC ({{ $row['amb_count'] }} amb. · {{ $row['inst_count'] }} inst.)</small>@if($row['observed_count'])<span class="badge amber">{{ $row['observed_count'] }} {{ $row['observed_count'] === 1 ? 'observada' : 'observadas' }}</span>@endif</span></td>
<td data-label="Ambulatorio"><span class="cell-stack"><strong>Total $ {{ App\Services\PortfolioService::displayCents($row['amb_total']) }}</strong><small>Cobrado $ {{ App\Services\PortfolioService::displayCents($row['amb_collected']) }}</small><small>Pendiente $ {{ App\Services\PortfolioService::displayCents($row['amb_pending']) }}</small></span></td>
<td data-label="ETP Institucional"><span class="cell-stack"><strong>Total $ {{ App\Services\PortfolioService::displayCents($row['inst_total']) }}</strong><small>Cobrado $ {{ App\Services\PortfolioService::displayCents($row['inst_collected']) }}</small><small>Pendiente $ {{ App\Services\PortfolioService::displayCents($row['inst_pending']) }}</small></span></td>
<td data-label="Total período"><span class="cell-stack"><strong>$ {{ App\Services\PortfolioService::displayCents($row['total_invoiced']) }}</strong><small>Cobrado $ {{ App\Services\PortfolioService::displayCents($row['total_collected']) }}</small><small>Pendiente $ {{ App\Services\PortfolioService::displayCents($row['total_pending']) }}</small></span></td>
<td data-label="Acción">@if((int)$row['pending_count'] > 0)<a class="btn btn-outline-secondary" href="{{ route('portfolio',['periodo'=>$row['period']]) }}">Ver cartera</a>@else<span class="badge">Saldado</span>@endif</td>
</tr>
@endforeach
</tbody></table></div></section>
@endif
</div>