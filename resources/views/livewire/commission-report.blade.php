<div>
<div class="page-heading"><div><span class="section-kicker">REPORTES</span><h1>Auditoría de comisiones por clínica</h1><p class="muted">Rendiciones pagadas y facturas cobradas sin comisión normal registrada.</p></div>@if($valid)<a class="btn btn-outline-secondary" href="{{ route('commission-report.pdf',$filters) }}">Descargar PDF</a>@endif</div>
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
<section class="card panel mb-3"><div class="card-header table-toolbar document-toolbar">
<label class="filter-label"><span class="filter-caption">Clínica</span><select class="form-select" wire:model.live="clinic" aria-label="Clínica del reporte"><option value="">Todas</option>@foreach($clinics as $item)<option value="{{ $item->cli_id }}">{{ $item->cli_nombre }}</option>@endforeach</select></label>
<label class="filter-label"><span class="filter-caption">Rendición desde</span><input class="form-control" type="date" wire:model.live="from" aria-label="Rendición desde"></label>
<label class="filter-label"><span class="filter-caption">Rendición hasta</span><input class="form-control" type="date" wire:model.live="to" aria-label="Rendición hasta"></label>
</div>@if($clinic!==''||$from!==''||$to!=='')<div class="document-filter-note"><span class="muted">El resumen y el PDF reflejan los filtros aplicados.</span><button class="btn btn-link text-button" wire:click="clearFilters">Limpiar filtros</button></div>@endif</section>
<section class="stat-grid financial-summary" aria-label="Totales de auditoría de comisiones">
<article class="card stat"><span>Clínicas incluidas</span><strong>{{ $totals['clinics_count'] }}</strong><small>Con rendiciones o pendientes</small></article>
<article class="card stat"><span>Rendiciones pagadas</span><strong>{{ $totals['settlements_count'] }}</strong><small>{{ $totals['paid_items_count'] }} {{ $totals['paid_items_count'] === 1 ? 'ítem rendido' : 'ítems rendidos' }}</small></article>
<article class="card stat"><span>Total pagado en comisiones</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['paid_total']) }}</strong><small>Importe real entregado</small></article>
<article class="card stat"><span>FC cobradas pendientes</span><strong>{{ $totals['pending_count'] }}</strong><small>{{ $totals['pending_with_issue'] ? $totals['pending_with_issue'].' para revisar' : 'Sin comisión normal registrada' }}</small></article>
<article class="card stat"><span>Bruto facturado pendiente</span><strong>$ {{ App\Services\PortfolioService::displayCents($totals['pending_gross']) }}</strong><small>Base e importe final por determinar</small></article>
</section>
<div class="notice mb-3"><p>El filtro de fechas aplica a las rendiciones pagadas; las facturas cobradas pendientes muestran la situación actual pendiente de cada clínica incluida.</p><p>No se prorratean retenciones bancarias ni se estima pasivo exigible: en comisiones pendientes el neto por factura y el importe final acordado se determinan manualmente al rendir.</p></div>
<p class="muted" wire:loading>Actualizando auditoría…</p>
@forelse($groups as $group)
<section class="card panel mb-3" wire:key="commission-report-{{ $group['id'] }}" aria-label="Clínica {{ $group['name'] }}">
<div class="card-header panel-heading"><div><h2>{{ $group['name'] }}</h2><p class="muted">Catálogo actual: {{ $group['catalog_percentage'] }} %@if($group['is_own']) · Consultorio propio @endif</p></div><a class="btn btn-outline-secondary" href="{{ route('commissions') }}">Ir a comisiones</a></div>
<dl class="detail-grid">
<div><dt>Rendiciones pagadas</dt><dd>{{ $group['settlements_count'] }} ({{ $group['paid_items_count'] }} {{ $group['paid_items_count'] === 1 ? 'ítem' : 'ítems' }})</dd></div>
<div><dt>Total pagado</dt><dd>$ {{ App\Services\PortfolioService::displayCents($group['paid_total']) }}</dd></div>
<div><dt>FC pendientes de comisión</dt><dd>{{ $group['pending_count'] }}@if($group['pending_with_issue']) ({{ $group['pending_with_issue'] }} por revisar)@endif</dd></div>
<div><dt>Bruto pendiente (sin pasivo estimado)</dt><dd>$ {{ App\Services\PortfolioService::displayCents($group['pending_gross']) }}</dd></div>
</dl>
<h3 class="mt-3 mb-2">Pagado — Rendiciones registradas</h3>
@if($group['settlements']->isEmpty())
<p class="muted">Sin rendiciones registradas para los filtros seleccionados.</p>
@else
<div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Rendiciones pagadas de {{ $group['name'] }}"><table class="table table-vcenter"><thead><tr><th>Rendición</th><th>Total entregado</th><th>Comprobantes incluidos</th></tr></thead><tbody>
@foreach($group['settlements'] as $settlement)
<tr>
<td data-label="Rendición"><span class="cell-stack"><a href="{{ route('commissions',['rendicion'=>$settlement['id']]) }}">Rendición #{{ $settlement['id'] }}</a><strong>{{ $settlement['date'] }}</strong>@if(filled($settlement['reference']))<small>Hoja: {{ $settlement['reference'] }}</small>@endif @if($settlement['clinic_snapshot'])<small>Sede registrada: {{ $settlement['clinic_snapshot'] }}</small>@endif</span></td>
<td data-label="Total entregado"><span class="cell-stack"><strong>$ {{ App\Services\PortfolioService::displayCents($settlement['paid']) }}</strong>@if($settlement['ioma'])<small>IOMA incluido: $ {{ App\Services\PortfolioService::displayCents($settlement['ioma']) }}</small>@endif @if($settlement['private'])<small>Particulares incluido: $ {{ App\Services\PortfolioService::displayCents($settlement['private']) }}</small>@endif</span></td>
<td data-label="Comprobantes incluidos">@forelse($settlement['items'] as $item)<div class="cell-stack mb-2"><strong><a href="{{ route('invoices',['comprobante'=>$item['invoice_id']]) }}">{{ $item['invoice'] }}</a> · {{ $item['type'] }} · $ {{ App\Services\PortfolioService::displayCents($item['paid']) }}</strong><small>{{ $item['patient'] }} · {{ $item['period'] }}</small>@if($item['base']!==null)<small>Base neta $ {{ App\Services\ExactDecimal::display($item['base']) }} · {{ $item['percentage'] }} % histórico</small>@endif</div>@empty<span class="muted">Sin ítems de factura detallados.</span>@endforelse</td>
</tr>
@endforeach
</tbody></table></div>
@endif
<h3 class="mt-4 mb-2">Pendiente — FC cobradas sin comisión normal</h3>
@if($group['pending']->isEmpty())
<p class="muted">No hay facturas cobradas pendientes de comisión normal en esta clínica.</p>
@else
<div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Pendientes de {{ $group['name'] }}"><table class="table table-vcenter"><thead><tr><th>Factura / paciente</th><th>Acreditación</th><th>Bruto FC</th><th>Contexto y situación</th></tr></thead><tbody>
@foreach($group['pending'] as $row)
<tr>
<td data-label="Factura / paciente"><span class="cell-stack"><a href="{{ route('invoices',['comprobante'=>$row['id']]) }}">{{ $row['invoice'] }}</a><strong>{{ $row['patient'] }}</strong><small>{{ $row['period'] }} · {{ $row['coverage'] }}</small></span></td>
<td data-label="Acreditación">@if($row['bank_id'])<span class="cell-stack"><a href="{{ route('collections',['acreditacion'=>$row['bank_id']]) }}">OP {{ $row['op'] }}</a><small>{{ $row['accredited_on'] }}</small></span>@else<span class="muted">Requiere revisar imputación</span>@endif</td>
<td data-label="Bruto FC">$ {{ App\Services\PortfolioService::displayCents($row['gross']) }}</td>
<td data-label="Contexto y situación"><span class="cell-stack">@if($row['percentage']!==null)<span class="badge">{{ $row['percentage'] }} % histórico</span>@else<span class="badge amber">Sin % histórico</span>@endif @if($row['issue'])<small>{{ $row['issue'] }}</small>@else<small>Lista para rendir; importe final por determinar.</small>@endif</span></td>
</tr>
@endforeach
</tbody></table></div>
@endif
</section>
@empty
<div class="card empty-state"><h2>{{ $valid ? 'Sin datos de comisiones para estos filtros' : 'Revisá los filtros indicados' }}</h2><p>El reporte no realiza liquidaciones ni estima comisiones sin acuerdo.</p></div>
@endforelse
</div>