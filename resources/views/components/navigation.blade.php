@php
    $items = [['/inicio','Inicio','layout-dashboard','inicio'],['/pacientes','Pacientes','users','pacientes*'],['/facturas','Facturas','receipt-text','facturas'],['/cobros','Cobros','receipt-text','cobros'],['/recibos','Recibos','file-text','recibos'],['/comisiones','Comisiones','receipt-text','comisiones*'],['/reportes/cobros','Reporte de cobros','file-text','reportes/cobros*'],['/reportes/comisiones','Auditoría comisiones','file-text','reportes/comisiones*'],['/reportes/balanza','Balanza mensual','file-text','reportes/balanza*'],['/cartera','Cartera pendiente','receipt-text','cartera*'],['/alertas','Alertas de cobro','file-text','alertas'],['/agenda','Agenda','calendar-days','agenda']];
    if(auth()->user()->can('administrar')) {
        $items = array_merge($items, [['/gestion/clinicas','Clínicas y sedes','heart-pulse','gestion/clinicas'],['/gestion/obras-sociales','Obras sociales','shield-check','gestion/obras-sociales'],['/gestion/resoluciones','Aranceles','list-filter','gestion/resoluciones'],['/gestion/usuarios','Usuarios','user-round-cog','gestion/usuarios'],['/auditoria','Auditoría','file-text','auditoria'],['/configuracion','Configuración','settings-2','configuracion']]);
    }
@endphp
@foreach($items as [$url,$label,$icon,$pattern])
<a href="{{ $url }}" @class(['nav-link', 'selected'=>request()->is($pattern)]) @if(request()->is($pattern)) aria-current="page" @endif title="{{ $label }}"><x-icon :name="$icon"/><span class="nav-label">{{ $label }}</span></a>
@endforeach
