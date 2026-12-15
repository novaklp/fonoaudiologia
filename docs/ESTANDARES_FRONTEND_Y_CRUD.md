# Estándares profesionales de Frontend, Diseño y Consistencia CRUD — Gestión Fono

Manual operativo único para construir, auditar y evolucionar cualquier vista o CRUD de Gestión Fono manteniendo **exactamente la misma línea visual, estructural y de interacción** en todo el sistema.

---

## 1. Fundamentos del Design System

### Motor visual y regla de no mezcla
- **Framework único**: Tabler (`@tabler/core 1.7.5`, fijado exactamente en `package.json` y `package-lock.json`), compilado localmente vía Vite 6.
- **Entrada CSS**: `resources/css/app.css` importa `@tabler/core/dist/css/tabler.min.css` en la línea 1 y agrega solo la capa de composición del consultorio (shell, tablas adaptables, modales Livewire, verificación documental, wizard).
- **Interactividad**: Livewire 3 + Alpine.js (incluido en Livewire). **Prohibido** importar Bootstrap JS, Tabler JS, una segunda copia de Alpine o Tailwind.
- **Cero recursos remotos**: fuentes de sistema, iconos SVG locales de Lucide en `resources/icons/lucide/` vía `<x-icon name="...">`. No usar CDN ni Google Fonts.

### Tokens visuales reales (`resources/css/app.css`)
| Token / propiedad | Valor vigente | Uso |
|---|---|---|
| `--tblr-font-sans-serif` | `Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif` | Tipografía única |
| Tamaño base / jerarquía | `body: 14px` · `h1: 26px` (`-0.6px`) · `h2: 18px` · `h3: 15px` | Escala consistente |
| `--tblr-primary` / `--accent` | `#2563eb` (hover/activo `#1d4ed8`, fondo suave `#eff6ff`) | Acción primaria y foco |
| `--tblr-body-bg` / `--paper` | `#f4f7fb` | Fondo de página |
| Superficie de tarjetas/modales | `#ffffff` | `.card`, `.modal-content`, `.sidebar`, `.topbar` |
| `--tblr-border-color` / `--line` | `#e2e8f0` | Bordes y separadores |
| `--ink` / `--muted` | `#0f172a` / `#5b6b82` | Texto principal y secundario |
| `--app-gutter` | `32px` (desktop) → `24px` (tablet) → `16px` (móvil) | Padding horizontal común |
| Foco accesible | `outline: 3px solid #2563eb; outline-offset: 3px` | `:focus-visible` global |
| Cifras e importes | `font-variant-numeric: tabular-nums` | Montos, DNI, períodos, totales |

### Semántica de estados (Badges y avisos)
- **Verde (`green` / `.is-ok` / `.field-pill-extracted`)**: activo, aprobada, cobrada, confirmado, leído del archivo.
- **Azul (`blue` / `.notice.info` / `.field-pill-profile`)**: presentada, enviada, dato de la ficha, información contextual.
- **Ámbar (`amber` / `.is-warn` / `.notice`)**: de baja, observada, pendiente de revisión, advertencia no bloqueante.
- **Rojo (`red` / `.is-error` / `.notice.error` / `.field-pill-missing`)**: anulada, error bloqueante, conflicto de DNI, campo obligatorio faltante.
- Nunca comunicar un estado solo con color: acompañar siempre con texto explícito.

### Iconos permitidos (`<x-icon name="...">`)
Lista cerrada en `resources/views/components/icon.blade.php`:
`layout-dashboard`, `users`, `receipt-text`, `calendar-days`, `heart-pulse`, `list-filter`, `user-round-cog`, `settings-2`, `panel-left-close`, `menu`, `log-out`, `search`, `plus`, `x`, `arrow-up-right`, `file-text`, `shield-check`.
Para incorporar un icono nuevo de Lucide: copiar el SVG revisado en `resources/icons/lucide/`, conservar licencia y declararlo en `$icons` de `icon.blade.php`.

---

## 2. Shell y navegación compartida

- **Layout único autenticado**: `resources/views/components/layouts/app.blade.php` (`x-layouts.app`).
- **Layout de acceso**: `resources/views/components/layouts/guest.blade.php` (`x-layouts.guest`).
- **Composición Shell Grid**:
  - Desktop (`>= 992px`): `grid-template-columns: 232px minmax(0,1fr)` (contraída `80px`); sidebar `position: sticky; height: 100dvh; overflow-y: auto`.
  - Móvil (`< 992px`): barra inferior fija (`.bottom-nav`) con 4 accesos directos + botón **Más** que abre `#mobile-menu` con `x-trap.inert.noscroll`.
  - `html { scrollbar-gutter: stable; }` para evitar saltos laterales.
- **Agrupación del menú (`x-navigation`)**:
  1. *Clínica*: Inicio, Pacientes, Agenda.
  2. *Facturación y cobros*: Facturas, Cobros, Recibos, Comisiones, Cartera pendiente, Alertas de cobro.
  3. *Reportes*: Reporte de cobros, Auditoría comisiones, Balanza mensual, Libro maestro Excel.
  4. *Administración* (solo `@can('administrar')`): Clínicas y sedes, Obras sociales, Aranceles, Usuarios, Auditoría, Configuración.
- Al crear una ruta nueva, registrar también su título contextual en `$sectionTitle` dentro de `layouts/app.blade.php`.

---

## 3. Anatomía obligatoria de toda vista CRUD

Para mantener la misma línea profesional en cada CRUD, **todas** las pantallas de gestión deben seguir exactamente este orden y estructura HTML/Blade (referencia canónica: `resources/views/livewire/patient-directory.blade.php`):

### Bloque 1 — Encabezado de página (`.page-heading`)
```blade
<div class="page-heading">
    <div>
        <span class="section-kicker">ÁREA DEL MÓDULO</span>
        <h1>Título del módulo</h1>
        <p class="muted">Subtítulo breve y claro del propósito de la pantalla.</p>
    </div>
    @can('create', App\Models\Entidad::class)
        <button class="btn btn-primary" wire:click="create">
            <x-icon name="plus"/> Agregar entidad
        </button>
    @endcan
</div>
```
- Una sola acción primaria (`btn btn-primary`) a la derecha; acciones secundarias (ej. exportar PDF/XLSX) como `btn btn-outline-secondary`.
- Proteger siempre botones de escritura con `@can(...)`.

### Bloque 2 — Feedback y avisos operativos
- Éxito tras guardar: `@if(session('status'))<div class="alert alert-success app-status" role="status">✓ {{ session('status') }}</div>@endif`.
- Dependencias faltantes o avisos contextuales: `<div class="notice">...</div>`, `.notice.info` o `.notice.error` (con `role="alert"` si es error).

### Bloque 3 — Resumen / KPIs (opcional según módulo)
- Contadores compactos: `.patient-summary`.
- Métricas financieras/reportes: `.stat-grid.financial-summary` (grilla `auto-fit` con `tabular-nums`, pasa a 1 columna bajo `575.98px`).

### Bloque 4 — Panel de tabla y filtros (`<section class="card panel">`)
1. **Barra de filtros (`.card-header.table-toolbar`)**:
   - Usar `.filter-grid-four` cuando haya 4 filtros (2×2 en desktop medio, 4×1 desde `1400px`, 1 columna en `< 575.98px`).
   - Cada filtro tiene etiqueta visible (`.filter-caption`) + `aria-label` accesible.
   - Búsqueda con `wire:model.live.debounce.300ms="search"` e icono `<x-icon name="search"/>`.
   - Selectores con `class="form-select"` y `wire:model.live`.
   - Incluir nota de filtros activos y botón `Limpiar filtros` (`btn btn-outline-secondary`) cuando haya filtros aplicados.
2. **Tabla adaptable → Tarjetas móviles**:
   ```blade
   <div class="table-responsive table-wrap" tabindex="0" role="region" aria-label="Tabla de registros; podés desplazarla horizontalmente si es necesario">
       <table class="table table-vcenter">
           <thead><tr><th>...</th><th>Acciones</th></tr></thead>
           <tbody>
               @forelse($rows as $row)
                   <tr wire:key="entidad-{{ $row->pk }}">
                       <td data-label="Columna">
                           <span class="cell-stack">
                               <strong>{{ $row->titulo }}</strong>
                               <small>{{ $row->subtitulo }}</small>
                           </span>
                       </td>
                       <td data-label="Acciones">
                           <div class="row-actions">
                               <button class="btn btn-link text-button" wire:click="show({{ $row->pk }})">Ver</button>
                               @can('update', $row)
                                   <button class="btn btn-link text-button" wire:click="edit({{ $row->pk }})">Editar</button>
                               @endcan
                           </div>
                       </td>
                   </tr>
               @empty
                   <tr><td colspan="N"><div class="empty-state">...</div></td></tr>
               @endforelse
           </tbody>
       </table>
   </div>
   <div class="app-pagination">{{ $rows->links() }}</div>
   ```
   - **Reglas obligatorias en tablas**:
     - Siempre `wire:key` único por fila.
     - Siempre `data-label="..."` en cada `<td>` para su conversión automática a tarjeta rotulada bajo `768px`.
     - Nunca `overflow: hidden` en la tarjeta contenedora de tabla.
     - Estado vacío (`.empty-state`) diferencia claramente "sin coincidencias por filtros" (ofrece `Limpiar filtros`) de "sin registros todavía" (ofrece acción primaria si tiene permiso).

### Bloque 5 — Modales de formulario y detalle (`.app-backdrop` + `.app-dialog`)
```blade
@if($showForm)
<div class="app-backdrop" x-data x-on:keydown.escape.window="$wire.set('showForm', false)">
    <section class="modal-content app-dialog" role="dialog" aria-modal="true" aria-labelledby="form-title" x-trap.inert.noscroll="true">
        <div class="modal-header modal-heading">
            <div>
                <span class="section-kicker">{{ $editing ? 'ACTUALIZAR' : 'NUEVO REGISTRO' }}</span>
                <h2 id="form-title">{{ $editing ? 'Editar ...' : 'Agregar ...' }}</h2>
            </div>
            <button class="btn btn-icon btn-ghost-secondary icon-button" type="button" wire:click="$set('showForm', false)" aria-label="Cerrar formulario">
                <x-icon name="x"/>
            </button>
        </div>
        <form wire:submit="save">
            <div class="form-grid">
                @error('form.record')<p class="error wide" role="alert">{{ $message }}</p>@enderror
                <x-form-field label="Nombre" model="form.name" :wide="true"/>
                ...
            </div>
            <div class="modal-footer form-actions">
                <button class="btn btn-outline-secondary" type="button" wire:click="$set('showForm', false)">Cancelar</button>
                <button class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Guardar</button>
            </div>
        </form>
    </section>
</div>
@endif
```
- **Reglas obligatorias en modales**:
  - Usar siempre `.app-backdrop` y `.app-dialog` (nunca `.modal`/`.modal-backdrop` de Bootstrap).
  - Conservar `role="dialog"`, `aria-modal="true"`, `aria-labelledby`, `x-trap.inert.noscroll="true"` y cierre por `Escape`.
  - Encabezado y pie fijos; cuerpo `.form-grid` desplazable (2 columnas en desktop, 1 en móvil; usar `:wide="true"` para campos de ancho completo).
  - Usar `<x-form-field>` siempre que sea posible (genera `id`, `aria-labelledby`, `aria-invalid`, `aria-describedby`, `role="alert"` y pills de estado).
  - Deshabilitar el botón de envío durante carga con `wire:loading.attr="disabled" wire:target="save"`.
  - En modales de detalle: usar `<dl class="detail-grid">`, `.detail-context` y `<x-audit-timeline :logs="$history" :presenter="$presenter"/>`.

---

## 4. Patrones UI avanzados ya estandarizados

1. **Verificación documental guiada (`Autorizaciones` y `Facturas`)**:
   - Usar `.verification-card` con variantes `.is-ok`, `.is-warn` o `.is-error`.
   - Composición fija: `.verification-card-header` → `.verification-match-bar` (`.match-ok`/`.match-warn`/`.match-error`) → `.verification-card-body` (`.verification-kv-grid`, `.verification-missing-strip`, `.verification-warnings`) → `.verification-card-footer`.
   - Marcar campos con `<x-form-field :state="$this->fieldState('...')">` (`extracted` = `✓ Leído del archivo`, `missing` = `Falta completar`, `profile` = `De la ficha`).
   - Ante conflicto de DNI, mostrar `.is-error` y deshabilitar el guardado también en UI (además del bloqueo obligatorio en servidor).
2. **Wizard multipaso (`Facturas`)**:
   - Usar `.wizard-steps` + botones `.wizard-step` (`.is-active`, `.is-done`) con `.wizard-step-num` y `.wizard-step-label`.
   - El avance se controla en servidor (`maxValidatedStep`); los pasos futuros permanecen `disabled` hasta aprobar la validación del paso anterior.
   - Resumen operativo del paso final con `.wizard-method-card` y `.wizard-checklist`.
3. **Selección de múltiples comprobantes (`Cobros` y `Comisiones`)**:
   - Usar `.invoice-selection` + `.invoice-choice` con `.invoice-choice-amount` (`white-space: nowrap; tabular-nums`) y `.allocation-summary` al pie.
4. **Reportes y exportaciones**:
   - Misma estructura `page-heading` + toolbar de filtros persistentes por URL (`#[Url]`) + `.financial-summary` + tabla/tarjetas.
   - Si un filtro es inválido, mostrar error claro y bloquear el botón de descarga PDF/XLSX (sin caer silenciosamente a exportar todo).

---

## 5. Prohibiciones estrictas (para no romper la unidad visual)

- **No** crear estilos inline (`style="..."`) ni hojas CSS paralelas por módulo.
- **No** introducir otro framework CSS, iconos externos ni fuentes CDN.
- **No** colocar degradados, sombras exageradas o colores fuera de la paleta definida.
- **No** usar `overflow: hidden` en contenedores de tablas o tarjetas que recorten columnas o controles.
- **No** mostrar botones, contadores o estados ficticios sin backend real.
- **No** usar `float` para formatear importes ni truncar cifras monetarias con `text-overflow: ellipsis`.

---

## 6. Checklist obligatorio de cierre por CRUD / Vista

Antes de marcar cualquier pantalla como terminada:
- [ ] Compilación limpia: `npm run build` y `.runtime\php\php.exe artisan view:cache` seguido de `view:clear`.
- [ ] Roles verificados en navegador: `admin` (alta/edición/acciones) y `profesional` (solo lectura/descarga, sin botones de escritura ni errores `403` visibles al navegar).
- [ ] Estados completos probados: vacío inicial, sin resultados por filtro, carga (`wire:loading`), error de validación del servidor, guardado exitoso y **persistencia tras recargar (`F5`)**.
- [ ] Responsive medido sin desbordes horizontales (`scrollWidth <= clientWidth` en documento, tarjetas y modales) en **`1440px`**, **`768px`**, **`390px`** y **`320px`**.
- [ ] Consola del navegador con **0 errores JS** y **0 advertencias de Livewire/Alpine**.
- [ ] Teclado y accesibilidad básica: `Tab`, `Escape` en modales, retorno de foco y etiquetas visibles en todos los campos/filtros.
