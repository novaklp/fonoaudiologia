<x-layouts.app>
@php
    $receiptQueue = app(App\Services\ReceiptQueueService::class)->summary();
    $gapCount = app(App\Services\SaltoCronologicoService::class)->query()->count();
    $portfolioTotals = auth()->user()->can('viewAny', App\Models\Factura::class)
        ? app(App\Services\PortfolioService::class)->snapshot([])['totals']
        : ['balance' => '0', 'count' => 0];
    $balanceTotals = auth()->user()->can('viewAny', App\Models\CobroBancario::class)
        ? app(App\Services\MonthlyBalanceService::class)->snapshot([])['totals']
        : ['total_collected' => '0', 'collected_count' => 0, 'total_pending' => '0', 'pending_count' => 0];
    $activePatients = App\Models\Paciente::where('pac_estado', 'activo')->count();
    $clinicsCount = App\Models\Clinica::count();
    $coveragesCount = App\Models\ObraSocial::count();
@endphp
<div class="page-heading"><div><h1>Inicio</h1><p class="muted">Resumen operativo y financiero del consultorio.</p></div><span class="date-pill">{{ now(config('consultorio.timezone'))->locale('es')->isoFormat('D [de] MMMM, YYYY') }}</span></div>
@if($gapCount)<div class="notice"><strong>{{ $gapCount }} {{ $gapCount === 1 ? 'comprobante con salto de cobro' : 'comprobantes con salto de cobro' }}</strong><p>Hay períodos pendientes con un mes posterior cobrado. <a href="{{ route('collection-alerts') }}">Revisar alertas de cobro</a></p></div>@endif
<section class="stat-grid" aria-label="Datos del consultorio">
<a class="card stat stat-link" href="{{ route('portfolio') }}"><div><span>Cartera pendiente</span><x-icon name="receipt-text"/></div><strong>$ {{ App\Services\PortfolioService::displayCents($portfolioTotals['balance']) }}</strong><small>{{ $portfolioTotals['count'] }} {{ $portfolioTotals['count'] === 1 ? 'factura exigible' : 'facturas exigibles' }}</small></a>
<a class="card stat stat-link" href="{{ route('balance-report') }}"><div><span>Facturado cobrado</span><x-icon name="file-text"/></div><strong>$ {{ App\Services\PortfolioService::displayCents($balanceTotals['total_collected']) }}</strong><small>{{ $balanceTotals['collected_count'] }} {{ $balanceTotals['collected_count'] === 1 ? 'comprobante saldado' : 'comprobantes saldados' }}</small></a>
<a class="card stat stat-link" href="{{ route('receipts') }}"><div><span>Recibos pendientes</span><x-icon name="file-text"/></div><strong>{{ $receiptQueue['pending'] }}</strong><small>{{ $receiptQueue['elapsed'] }} con plazo transcurrido</small></a>
<a class="card stat stat-link" href="{{ route('patients') }}"><div><span>Pacientes activos</span><x-icon name="users"/></div><strong>{{ $activePatients }}</strong><small>{{ $clinicsCount }} sedes · {{ $coveragesCount }} obras sociales</small></a>
</section>
<div class="dashboard-columns"><section class="card panel"><div class="card-header panel-heading"><h2>Gestión diaria</h2><span class="badge">Accesos directos</span></div>
@foreach([
    'Clínica y facturación' => [
        ['/pacientes','Pacientes','Fichas, autorizaciones, horarios y documentos.','users'],
        ['/agenda','Agenda semanal','Horarios de atención y disponibilidad.','calendar-days'],
        ['/facturas','Facturas y notas de crédito','Comprobantes ARCA, presentaciones y reemplazos.','receipt-text'],
    ],
    'Cobros y rendiciones' => [
        ['/cobros','Cobros','Acreditaciones y cancelación de facturas completas.','receipt-text'],
        ['/recibos','Recibos','Tareas y plazos desde la acreditación.','file-text'],
        ['/comisiones','Comisiones y rendiciones','Pagos completos por factura y comprobantes privados.','receipt-text'],
        ['/cartera','Cartera pendiente','Saldos por paciente y reporte PDF.','receipt-text'],
        ['/alertas','Alertas de cobro','Períodos pendientes con otro posterior cobrado.','file-text'],
    ],
    'Reportes y auditoría' => [
        ['/reportes/cobros','Reporte de cobros','Acreditaciones, comisiones y recibos vinculados.','file-text'],
        ['/reportes/comisiones','Auditoría de comisiones','Pagado vs. pendiente por clínica y reporte PDF.','file-text'],
        ['/reportes/balanza','Balanza mensual','Cobrado vs. en auditoría y ETP institucional.','file-text'],
    ],
] as $groupName => $links)
<div class="dashboard-group-title">{{ $groupName }}</div>
@foreach($links as [$url,$title,$description,$icon])
<a class="task-row" href="{{ $url }}"><span class="task-icon"><x-icon :name="$icon"/></span><span><strong>{{ $title }}</strong><small>{{ $description }}</small></span><x-icon name="arrow-up-right" class="arrow"/></a>
@endforeach
@endforeach
@can('administrar')<div class="dashboard-group-title">Sistema</div><a class="task-row" href="/configuracion"><span class="task-icon"><x-icon name="settings-2"/></span><span><strong>Configuración</strong><small>Datos del consultorio y preferencias.</small></span><x-icon name="arrow-up-right" class="arrow"/></a>@endcan
</section><div class="d-flex flex-column gap-3"><section class="card panel" aria-label="Pendientes de recibos"><div class="card-header panel-heading"><h2>Pendientes de recibos</h2><span class="badge">{{ $receiptQueue['pending'] }} {{ $receiptQueue['pending'] === 1 ? 'tarea' : 'tareas' }}</span></div>
@foreach([['elapsed','Plazo transcurrido','Pendientes cuya fecha límite ya pasó.'],['incomplete','Plazo por revisar','Faltan datos históricos para determinar el plazo.'],['within_term','Dentro de plazo','Pendientes con fecha límite vigente.']] as [$key,$label,$hint])<a class="task-row" href="{{ route('receipts',['plazo'=>$key]) }}" aria-label="{{ $label }}: {{ $receiptQueue[$key] }} {{ $receiptQueue[$key] === 1 ? 'recibo' : 'recibos' }}"><span class="task-icon"><x-icon name="file-text"/></span><span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span><span class="badge {{ $receiptQueue[$key] && $key !== 'within_term' ? 'amber' : '' }}">{{ $receiptQueue[$key] }}</span></a>@endforeach
<div class="document-filter-note"><span class="muted">Solo tareas pendientes; enviado y confirmado quedan fuera de estos avisos.</span></div></section><section class="card panel next-panel" id="proximos-modulos"><h2>Módulos pendientes</h2><p class="muted">Funciones aún no habilitadas.</p>
@foreach([['Notificaciones automáticas','Otros avisos y comunicaciones pendientes.'],['Anticipos y ajustes de comisiones','Compensaciones y agregados de IOMA/particulares.'],['Otros reportes','Libro maestro consolidado en Excel.']] as [$title,$detail])<div class="roadmap-row"><div><strong>{{ $title }}</strong><small>{{ $detail }}</small></div><span class="badge">Pendiente</span></div>@endforeach
</section></div></div></x-layouts.app>