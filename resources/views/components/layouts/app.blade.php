@php
    $sectionTitle = 'Gestión del consultorio';
    foreach ([
        'inicio' => 'Inicio · Tablero operativo',
        'pacientes*' => 'Pacientes y seguimiento',
        'agenda' => 'Agenda semanal',
        'facturas' => 'Facturas y presentaciones',
        'cobros' => 'Cobros y acreditaciones',
        'recibos' => 'Recibos de cobro',
        'comisiones*' => 'Comisiones y rendiciones',
        'cartera*' => 'Cartera pendiente',
        'alertas' => 'Alertas de cobro',
        'reportes/cobros*' => 'Reportes · Cobros, comisiones y recibos',
        'reportes/comisiones*' => 'Reportes · Auditoría de comisiones',
        'reportes/balanza*' => 'Reportes · Balanza mensual',
        'reportes/libro-maestro*' => 'Reportes · Libro maestro Excel',
        'gestion/*' => 'Administración del consultorio',
        'auditoria' => 'Auditoría del sistema',
        'configuracion' => 'Configuración',
    ] as $pattern => $label) {
        if (request()->is($pattern)) {
            $sectionTitle = $label;
            break;
        }
    }
@endphp
<!doctype html>
<html lang="es-AR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><meta name="color-scheme" content="light dark"><script>try{document.querySelector('meta[name="color-scheme"]').content=localStorage.getItem('color-scheme')??'light dark';}catch{}</script><meta name="theme-color" content="#1e6f5c"><link rel="manifest" href="/manifest.webmanifest"><link rel="icon" href="/icons/icon.svg" type="image/svg+xml"><title>Gestión Fono · Consultorio</title>@vite(['resources/css/app.css','resources/js/app.js'])@livewireStyles</head>
<body><a class="skip-link" href="#main-content">Ir al contenido</a>
<div class="shell" x-data="{collapsed:false,mobileMenu:false}" :class="{'collapsed':collapsed}" @keydown.escape.window="mobileMenu=false" @resize.window="if(window.innerWidth >= 992) mobileMenu=false">
    <aside class="sidebar" aria-label="Menú del consultorio">
        <a href="/inicio" class="brand"><img src="/icons/icon.svg" width="32" height="32" alt=""><span>Gestión<span class="brand-light"> Fono</span></span></a>
        <div class="workspace"><span class="avatar">FG</span><span class="nav-label"><strong>Consultorio</strong><small>María Florencia Guzmán</small></span></div>
        <nav class="main-nav" aria-label="Principal"><x-navigation/></nav>
        <div class="sidebar-bottom"><button class="collapse-button" @click="collapsed=!collapsed" :aria-expanded="!collapsed" :aria-label="collapsed ? 'Ampliar menú' : 'Contraer menú'" title="Contraer o ampliar menú"><x-icon name="panel-left-close"/><span class="nav-label">Contraer menú</span></button></div>
    </aside>
    <div class="workspace-main">
        <header class="topbar"><span class="topbar-title">{{ $sectionTitle }}</span><div class="user-menu"><button type="button" class="theme-toggle" onclick="window.toggleColorScheme && window.toggleColorScheme()" title="Cambiar tema claro u oscuro"><span class="theme-icon-to-dark"><x-icon name="moon"/><span class="visually-hidden">Cambiar a modo oscuro</span></span><span class="theme-icon-to-light"><x-icon name="sun"/><span class="visually-hidden">Cambiar a modo claro</span></span></button><span class="user-info"><strong>{{ auth()->user()->usu_nombre }}</strong><small>{{ auth()->user()->usu_rol === 'admin' ? 'Administración' : 'Profesional' }}</small></span><span class="avatar small">{{ mb_strtoupper(mb_substr(auth()->user()->usu_nombre,0,1)) }}</span><form method="post" action="/salir">@csrf<button class="logout" title="Cerrar sesión">Salir <x-icon name="log-out"/></button></form></div></header>
        <main class="workspace-content" id="main-content" tabindex="-1">{{ $slot }}</main>
        <footer class="page-footer">Gestión Fono <span>Consultorio · Gestión profesional</span></footer>
    </div>
    <nav class="bottom-nav" aria-label="Navegación móvil">
    @foreach([['/inicio','Inicio','layout-dashboard','inicio'],['/pacientes','Pacientes','users','pacientes*'],['/facturas','Facturas','receipt-text','facturas'],['/agenda','Agenda','calendar-days','agenda']] as [$url,$label,$icon,$pattern])
        <a href="{{ $url }}" @if(request()->is($pattern)) aria-current="page" @endif><x-icon :name="$icon"/>{{ $label }}</a>
    @endforeach
        <button @click="mobileMenu=true" :aria-expanded="mobileMenu" aria-controls="mobile-menu"><x-icon name="menu"/>Más</button>
    </nav>
    <div class="mobile-menu-backdrop" x-cloak x-show="mobileMenu" @click.self="mobileMenu=false">
        <section class="mobile-menu" id="mobile-menu" role="dialog" aria-modal="true" aria-labelledby="mobile-menu-title" x-trap.inert.noscroll="mobileMenu">
            <div class="modal-header modal-heading"><h2 id="mobile-menu-title">Menú del consultorio</h2><div class="d-inline-flex align-items-center gap-2"><button type="button" class="theme-toggle" onclick="window.toggleColorScheme && window.toggleColorScheme()" title="Cambiar tema claro u oscuro"><span class="theme-icon-to-dark"><x-icon name="moon"/><span class="visually-hidden">Cambiar a modo oscuro</span></span><span class="theme-icon-to-light"><x-icon name="sun"/><span class="visually-hidden">Cambiar a modo claro</span></span></button><button type="button" class="btn btn-icon btn-ghost-secondary icon-button" @click="mobileMenu=false" aria-label="Cerrar menú"><x-icon name="x"/></button></div></div>
            <nav class="main-nav" aria-label="Menú móvil completo"><x-navigation/></nav>
        </section>
    </div>
</div>@livewireScripts</body></html>