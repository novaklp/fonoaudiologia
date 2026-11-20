<x-layouts.app>
<div class="page-heading"><div><h1>Inicio</h1><p class="muted">Resumen de gestión del consultorio.</p></div><span class="date-pill">{{ now(config('consultorio.timezone'))->locale('es')->isoFormat('D [de] MMMM, YYYY') }}</span></div>
@php($gapCount = app(App\Services\SaltoCronologicoService::class)->query()->count())
@if($gapCount)<div class="notice"><strong>{{ $gapCount }} {{ $gapCount === 1 ? 'comprobante con salto de cobro' : 'comprobantes con salto de cobro' }}</strong><p>Hay períodos pendientes con un mes posterior cobrado. <a href="{{ route('collection-alerts') }}">Revisar alertas de cobro</a></p></div>@endif
<section class="stat-grid" aria-label="Datos del consultorio">
@foreach([['Pacientes activos',App\Models\Paciente::where('pac_estado','activo')->count(),'Fichas en seguimiento','users'],['Sedes registradas',App\Models\Clinica::count(),'Clínicas y consultorios','heart-pulse'],['Obras sociales',App\Models\ObraSocial::count(),'Coberturas configuradas','shield-check'],['Aranceles cargados',App\Models\ResolucionArancelaria::count(),'Resoluciones por período','list-filter']] as [$label,$value,$hint,$icon])
<article class="card stat"><div><span>{{ $label }}</span><x-icon :name="$icon"/></div><strong>{{ $value }}</strong><small>{{ $hint }}</small></article>
@endforeach
</section>
<div class="dashboard-columns"><section class="card panel"><div class="card-header panel-heading"><h2>Gestión diaria</h2><span class="badge">Accesos directos</span></div>
@foreach([['/pacientes','Pacientes','Fichas, autorizaciones, horarios y documentos.','users'],['/cobros','Cobros','Acreditaciones y cancelación de facturas completas.','receipt-text'],['/recibos','Recibos','Tareas y plazos desde la acreditación.','file-text'],['/cartera','Cartera pendiente','Saldos por paciente y reporte PDF.','receipt-text'],['/alertas','Alertas de cobro','Períodos pendientes con otro posterior cobrado.','file-text'],['/agenda','Agenda semanal','Horarios de atención y disponibilidad.','calendar-days'],['/facturas','Facturas y notas de crédito','Comprobantes ARCA, presentaciones y reemplazos.','receipt-text']] as [$url,$title,$description,$icon])
<a class="task-row" href="{{ $url }}"><span class="task-icon"><x-icon :name="$icon"/></span><span><strong>{{ $title }}</strong><small>{{ $description }}</small></span><x-icon name="arrow-up-right" class="arrow"/></a>
@endforeach
@can('administrar')<a class="task-row" href="/configuracion"><span class="task-icon"><x-icon name="settings-2"/></span><span><strong>Configuración</strong><small>Datos del consultorio y preferencias.</small></span><x-icon name="arrow-up-right" class="arrow"/></a>@endcan
</section><section class="card panel next-panel" id="proximos-modulos"><h2>Módulos pendientes</h2><p class="muted">Funciones aún no habilitadas.</p>
@foreach([['Entrega de recibos y notificaciones','Emisión, entrega y otros avisos pendientes de definición.'],['Comisiones','Rendiciones y control de duplicados.'],['Otros reportes','Consolidado, comisiones y balance mensual.']] as [$title,$detail])<div class="roadmap-row"><div><strong>{{ $title }}</strong><small>{{ $detail }}</small></div><span class="badge">Pendiente</span></div>@endforeach
</section></div></x-layouts.app>
