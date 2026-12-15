# Interfaz compartida de Gestión Fono

CHG-0015 · 20/11/2026. Sustituye la implementación visual de CHG-0010 ante el recorte y las inconsistencias reportadas por el usuario.

## Framework y responsabilidades
Tabler @tabler/core 1.7.5, versión exacta en package.json y lockfile, se distribuye localmente mediante Vite. Incorpora Bootstrap 5: usar card/card-header, table/table-vcenter/table-responsive, btn/btn-primary/btn-outline-secondary, form-control/form-select/form-check-input, alert y paginación Bootstrap Five de Laravel. Se retiraron Tailwind, su plugin de formularios y su configuración; PostCSS solo usa autoprefixer. No mezclar resets ni volver a reconstruir estos controles mediante CSS propio.

Livewire 3 conserva los bindings y el servidor; Alpine provisto por Livewire controla menú y foco. No cargar otra copia de Alpine ni JavaScript de Bootstrap/Tabler para controlar los mismos diálogos. La importación CSS del framework es la primera instrucción de resources/css/app.css. El resto compone layout, grillas clínicas, historial y adaptación de tablas; no contiene un segundo framework. Lucide sigue local y con licencia en resources/icons/lucide. Fuentes de sistema, sin CDN, Google Fonts ni recursos remotos en las vistas activas.

## Composición y márgenes
Sidebar 232 px solo desde 992 px; contraída 80 px. Antes de 992 px se usa navegación inferior con Más y menú completo según permisos. Shell Grid con columnas 232/80 px y minmax(0,1fr); sidebar sticky con altura de viewport y scroll propio. Contenido con min-width:0 y márgenes interiores 32/24/16 px según viewport; sin máximo aislado que desalineaba contenido y barras en ultraancho. html usa scrollbar-gutter:stable para evitar cambios laterales entre vistas cortas/largas y diálogos. No combinar la grilla con margin-left para compensar el sidebar. Espaciado consistente, superficies blancas, fondo #f6f8fb, borde #e2e8f0, texto principal de Tabler y un acento azul #2563eb. Evitar estilos individuales por módulo. Los botones usan variantes del framework sin degradados.

Tablas con scroll interno alcanzable por teclado y región rotulada cuando necesitan más ancho; ninguna tarjeta puede ocultar columnas mediante overflow:hidden. Por debajo de 768 px las filas se convierten en registros rotulados con data-label. Conservar acciones y etiquetas; no confiar únicamente en document.scrollWidth para probar márgenes: medir controles y contenedor interno, desplazándolo hasta el extremo para alcanzar la última columna. Los filtros tienen etiquetas visibles además de nombres accesibles. Montos y períodos se mantienen legibles sin cortar cifras.

## Formularios y diálogos
Componentes form-field y layouts/app/layouts/guest centralizados. app-backdrop y app-dialog evitan colisiones con .modal/.modal-backdrop de Bootstrap; app-status y app-pagination evitan las de toast/pagination. Diálogos usan modal-content/modal-header/modal-footer del framework con superficie blanca explícita, margen 24/12 px y altura máxima respecto de 100dvh. Formularios con cuerpo desplazable y encabezado/acciones siempre visibles; dos columnas, una en móvil. Los detalles conservan scroll y encabezado/pie pegados. Facturas agrupa Paciente y prestación, Importes, Datos fiscales y original. Conservar x-trap.inert.noscroll, Escape, retorno de foco, mensajes del servidor y estados de carga. No reducir controles para hacer caber formularios largos.

## Auditoría de cambios
Registrar impacto antes de implementar. Verificar datos/vacíos/errores/carga, administrador/profesional, persistencia, teclado, reflow a 320 px y breakpoints 767/768/991/992. Revisar cada módulo y formularios extensos en viewport de poca altura. Compilar y ejecutar regresión. No afirmar certificación WCAG por una revisión manual parcial. Sin cambios de negocio, servicios, relaciones, originales privados o caché. Ver cambios/CHG-0013.md para evidencia de esta entrega.

## Refuerzos CHG-0015
Encabezados con min-width:0, wrap de acciones y overflow-wrap:anywhere para datos extensos. Filtros en grilla con anchos iguales; filter-grid-four conserva 2×2 o 4×1 (una columna en móvil pequeño). Selección invoice-choice muestra identidad, paciente/período e importe completo sin truncar ni campo editable, con resumen y carga. Mantener la misma composición en futuras rendiciones de comisiones completas. Auditoría: 11 módulos × 7 anchos, menú contraído, texto extenso y selección de FC a 320 px. Ver cambios/CHG-0015.md.

## CHG-0020 — cartera
Mismo layout, tokens, filtros, tabla/tarjetas móviles y botones Tabler. Resumen financiero en dos columnas (una hasta 575 px) admite importes largos. Tabla de seis columnas conserva mínimo 960 px y estado legible desde tablet dentro del contenedor desplazable, sin extender documento; celular conserva tarjetas. Nota de filtros compartida permite salto de línea y botón sin compresión. Traducciones comunes de paginación en lang/es y es.json; sin editar vendor. PDF usa estilo documental A4 horizontal, sin recursos remotos.

## CHG-0021 — prioridades de recibos
Bandeja en Inicio reutiliza card/panel, task-row, task-icon y badge, con texto y número además de color. Pendientes de desarrollo permanecen debajo del panel operativo. Filtros de Recibos conservan layout común; nota/Limpiar filtros también en resultados válidos, error identificado por filtro, sin duplicar controles en vacío. Sin nuevas clases CSS ni cambio de framework.

## CHG-0028 — reporte de seguimiento
Reutiliza page-heading, filtros rotulados, financial-summary, paneles de acreditación, detail-grid y tablas/tarjetas adaptables. Sin nuevos tokens o estética aislada. PDF conserva formato documental horizontal con cuatro columnas y cabecera de cada acreditación, importes bancarios una vez por grupo y notas sobre alcance de los totales. Verificar escritorio/celular y exportación con datos ficticios en pestaña existente.

## CHG-0029 — auditoría de comisiones por clínica
Reutiliza page-heading, toolbar de filtros, financial-summary, paneles por clínica, detail-grid y tablas/tarjetas adaptables sin nuevas clases CSS ni estética aislada. PDF horizontal agrupa por clínica con secciones separadas para rendiciones pagadas y FC cobradas pendientes, notas de alcance y pie `Página X de Y`.

## CHG-0030 — balanza mensual
Reutiliza page-heading, toolbar de filtros (`month` y selectores), financial-summary, panel único de tabla/tarjetas móviles y enlace a Cartera sin CSS nuevo. PDF horizontal presenta ocho columnas fijas por período con fila de totales generales al pie y `Página X de Y`.

## CHG-0031 — pulido integral UX/UI y dashboard ejecutivo
Menú lateral y móvil agrupado en cuatro áreas (*Clínica*, *Facturación y cobros*, *Reportes* y *Administración* según permiso), topbar contextual por ruta y Dashboard en `/inicio` con cuatro KPIs reales clickeables y *Gestión diaria* agrupada. Se corrige `::picker-icon` y altura `38px` en `.form-select` (eliminando doble flecha en Chromium), contraste blanco de `.btn-outline-secondary`, variantes `.notice.error`/`.notice.info` alineadas al contenido, `.badge` semánticos redondeados, `tabular-nums` en cifras, `.financial-summary` en `auto-fit`, `.agenda-controls` horizontal y `.stat-grid` en una columna bajo `575.98px`. Mantiene Tabler 1.7.5, Lucide local, `scrollbar-gutter:stable` y ausencia de recursos remotos.

## CHG-0034 — libro maestro consolidado Excel
Reutiliza `page-heading`, filtros `month` en toolbar, `financial-summary` y tabla/tarjetas móviles describiendo las cinco hojas exportadas sin CSS nuevo.

## CHG-0037 a CHG-0044 — verificación documental, wizard multipaso y manual operativo
- **CHG-0037 a CHG-0039**: `<x-form-field :state>` con pills semánticas (`extracted` / `missing` / `profile`), `.verification-card` (`.is-ok` / `.is-warn` / `.is-error`), barra de identidad `.verification-match-bar` y grilla `.verification-kv-grid`.
- **CHG-0040 a CHG-0043**: stepper `.wizard-steps` / `.wizard-step` en Facturación, `.wizard-method-card` y `.wizard-checklist` heredando los 4 canales de Obras Sociales, y carga rápida inline de autorización dentro del modal de Facturas.
- **Manual operativo unificado (`CHG-0044`)**: consultar `ESTANDARES_FRONTEND_Y_CRUD.md` para los tokens vigentes, la anatomía obligatoria de cada CRUD/modal/tabla/reporte y el checklist de verificación responsive.
