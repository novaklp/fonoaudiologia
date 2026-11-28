<div>
<div class="page-heading"><div><span class="section-kicker">REPORTES</span><h1>Libro maestro Excel</h1><p class="muted">Exportación consolidada en cinco hojas con fórmulas de totales, formato moneda y filtros por período.</p></div>@if($valid)<a class="btn btn-primary" href="{{ route('master-workbook.xlsx',$filters) }}">Descargar Excel (.xlsx)</a>@endif</div>
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
<section class="card panel mb-3"><div class="card-header table-toolbar document-toolbar">
<label class="filter-label"><span class="filter-caption">Período desde</span><input class="form-control" type="month" wire:model.live="from" aria-label="Período desde"></label>
<label class="filter-label"><span class="filter-caption">Período hasta</span><input class="form-control" type="month" wire:model.live="to" aria-label="Período hasta"></label>
</div>@if($from!==''||$to!=='')<div class="document-filter-note"><span class="muted">El resumen y el archivo .xlsx incluyen los períodos filtrados.</span><button class="btn btn-link text-button" wire:click="clearFilters">Limpiar filtros</button></div>@endif</section>
<section class="stat-grid financial-summary" aria-label="Resumen del libro maestro">
<article class="card stat"><span>Ambulatorio vigente</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['amb_invoiced']) }}</strong><small>{{ $totals['amb_count'] }} FC · Cobrado $ {{ App\Services\PortfolioService::displayCents($totals['amb_collected']) }}</small></article>
<article class="card stat"><span>ETP Institucional vigente</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['inst_invoiced']) }}</strong><small>{{ $totals['inst_count'] }} FC · Cobrado $ {{ App\Services\PortfolioService::displayCents($totals['inst_collected']) }}</small></article>
<article class="card stat"><span>Cobros netos acreditados</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['banks_net']) }}</strong><small>{{ $totals['banks_count'] }} acreditaciones · Sin asignar $ {{ App\Services\PortfolioService::displayCents($totals['banks_unassigned']) }}</small></article>
<article class="card stat"><span>Rendiciones a clínicas</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['commissions_total']) }}</strong><small>{{ $totals['settlements_count'] }} hojas (OS + IOMA + Part.)</small></article>
</section>
<p class="muted" wire:loading>Actualizando vista previa…</p>
@if(!$valid)
<div class="card empty-state"><h2>Revisá los filtros indicados</h2><p>Corregí el rango de períodos para habilitar la descarga del archivo Excel.</p></div>
@else
<section class="card panel"><div class="card-header panel-heading"><h2>Hojas incluidas en el libro (.xlsx)</h2><span class="badge blue">5 hojas con fórmulas</span></div>
<div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Estructura del Libro Maestro Excel"><table class="table table-vcenter"><thead><tr><th>Hoja</th><th>Contenido</th><th>Registros</th></tr></thead><tbody>
<tr><td data-label="Hoja"><strong>Resumen Ejecutivo</strong></td><td data-label="Contenido">KPIs consolidados vinculados mediante fórmulas reales a las cuatro hojas de detalle.</td><td data-label="Registros">17 indicadores</td></tr>
<tr><td data-label="Hoja"><strong>Universo Ambulatorio</strong></td><td data-label="Contenido">Facturas FC ambulatorias vigentes (excluye NC, anuladas y reemplazadas), cobrado y saldo.</td><td data-label="Registros">{{ $totals['amb_count'] }}</td></tr>
<tr><td data-label="Hoja"><strong>Cobros y Lotes</strong></td><td data-label="Contenido">Acreditaciones bancarias reales, bruto, retenciones, neto, imputado y saldo sin asignar.</td><td data-label="Registros">{{ $totals['banks_count'] }}</td></tr>
<tr><td data-label="Hoja"><strong>Liquidaciones Clinicas</strong></td><td data-label="Contenido">Rendiciones a clínicas: comisiones OS, IOMA, Particulares y total entregado en hoja.</td><td data-label="Registros">{{ $totals['settlements_count'] }}</td></tr>
<tr><td data-label="Hoja"><strong>ETP Institucional</strong></td><td data-label="Contenido">Facturación institucional ETP vigente por período, sesiones, cobrado y saldo pendiente.</td><td data-label="Registros">{{ $totals['inst_count'] }}</td></tr>
</tbody></table></div></section>
@endif
</div>