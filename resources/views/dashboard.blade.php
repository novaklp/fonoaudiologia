<x-layouts.app>
<div class="page-heading"><div><h1>Inicio</h1><p class="muted">Resumen de gestión del consultorio.</p></div><span class="date-pill">{{ now(config('consultorio.timezone'))->locale('es')->isoFormat('D [de] MMMM, YYYY') }}</span></div>
<section class="stat-grid" aria-label="Datos del consultorio">
@foreach([['Pacientes activos',App\Models\Paciente::where('pac_estado','activo')->count(),'Fichas en seguimiento','users'],['Sedes registradas',App\Models\Clinica::count(),'Clínicas y consultorios','heart-pulse'],['Obras sociales',App\Models\ObraSocial::count(),'Coberturas configuradas','shield-check'],['Aranceles cargados',App\Models\ResolucionArancelaria::count(),'Resoluciones por período','list-filter']] as [$label,$value,$hint,$icon])
<article class="card stat"><div><span>{{ $label }}</span><x-icon :name="$icon"/></div><strong>{{ $value }}</strong><small>{{ $hint }}</small></article>
@endforeach
</section>
<div class="dashboard-columns"><section class="card panel"><div class="card-header panel-heading"><h2>Gestión diaria</h2><span class="badge">Accesos directos</span></div>
@foreach([['/pacientes','Pacientes','Fichas, autorizaciones, horarios y documentos.','users'],['/cobros','Cobros','Acreditaciones, retenciones e imputaciones a facturas.','receipt-text'],['/agenda','Agenda semanal','Horarios de atención y disponibilidad.','calendar-days'],['/facturas','Facturas y notas de crédito','Comprobantes ARCA, presentaciones y reemplazos.','receipt-text']] as [$url,$title,$description,$icon])
<a class="task-row" href="{{ $url }}"><span class="task-icon"><x-icon :name="$icon"/></span><span><strong>{{ $title }}</strong><small>{{ $description }}</small></span><x-icon name="arrow-up-right" class="arrow"/></a>
@endforeach
@can('administrar')<a class="task-row" href="/configuracion"><span class="task-icon"><x-icon name="settings-2"/></span><span><strong>Configuración</strong><small>Datos del consultorio y preferencias.</small></span><x-icon name="arrow-up-right" class="arrow"/></a>@endcan
</section><section class="card panel next-panel" id="proximos-modulos"><h2>Módulos pendientes</h2><p class="muted">Funciones aún no habilitadas.</p>
@foreach([['Recibos y alertas','Seguimiento de entrega y vencimientos.'],['Comisiones','Rendiciones y control de duplicados.'],['Reportes','Indicadores y exportaciones.']] as [$title,$detail])<div class="roadmap-row"><div><strong>{{ $title }}</strong><small>{{ $detail }}</small></div><span class="badge">Pendiente</span></div>@endforeach
</section></div></x-layouts.app>
