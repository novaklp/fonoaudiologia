# Interfaz compartida de Gestión Fono

CHG-0013 · 20/11/2026. Sustituye la implementación visual de CHG-0010 ante el recorte y las inconsistencias reportadas por el usuario.

## Framework y responsabilidades
Tabler @tabler/core 1.7.5, versión exacta en package.json y lockfile, se distribuye localmente mediante Vite. Incorpora Bootstrap 5: usar card/card-header, table/table-vcenter/table-responsive, btn/btn-primary/btn-outline-secondary, form-control/form-select/form-check-input, alert y paginación Bootstrap Five de Laravel. Se retiraron Tailwind, su plugin de formularios y su configuración; PostCSS solo usa autoprefixer. No mezclar resets ni volver a reconstruir estos controles mediante CSS propio.

Livewire 3 conserva los bindings y el servidor; Alpine provisto por Livewire controla menú y foco. No cargar otra copia de Alpine ni JavaScript de Bootstrap/Tabler para controlar los mismos diálogos. La importación CSS del framework es la primera instrucción de resources/css/app.css. El resto compone layout, grillas clínicas, historial y adaptación de tablas; no contiene un segundo framework. Lucide sigue local y con licencia en resources/icons/lucide. Fuentes de sistema, sin CDN, Google Fonts ni recursos remotos en las vistas activas.

## Composición y márgenes
Sidebar 232 px solo desde 992 px; contraída 80 px. Antes de 992 px se usa navegación inferior con Más y menú completo según permisos. Contenido con min-width:0, ancho máximo 1600 px y márgenes interiores 32/24/16 px según viewport. Espaciado consistente, superficies blancas, fondo #f6f8fb, borde #e2e8f0, texto principal de Tabler y un acento azul #2563eb. Evitar estilos individuales por módulo. Los botones usan variantes del framework sin degradados.

Tablas con scroll interno alcanzable por teclado y región rotulada cuando necesitan más ancho; ninguna tarjeta puede ocultar columnas mediante overflow:hidden. Por debajo de 768 px las filas se convierten en registros rotulados con data-label. Conservar acciones y etiquetas; no confiar únicamente en document.scrollWidth para probar márgenes: medir controles y contenedor interno, desplazándolo hasta el extremo para alcanzar la última columna. Los filtros tienen etiquetas visibles además de nombres accesibles. Montos y períodos se mantienen legibles sin cortar cifras.

## Formularios y diálogos
Componentes form-field y layouts/app/layouts/guest centralizados. app-backdrop y app-dialog evitan colisiones con .modal/.modal-backdrop de Bootstrap; app-status y app-pagination evitan las de toast/pagination. Diálogos usan modal-content/modal-header/modal-footer del framework con superficie blanca explícita, margen 24/12 px y altura máxima respecto de 100dvh. Formularios con cuerpo desplazable y encabezado/acciones siempre visibles; dos columnas, una en móvil. Los detalles conservan scroll y encabezado/pie pegados. Facturas agrupa Paciente y prestación, Importes, Datos fiscales y original. Conservar x-trap.inert.noscroll, Escape, retorno de foco, mensajes del servidor y estados de carga. No reducir controles para hacer caber formularios largos.

## Auditoría de cambios
Registrar impacto antes de implementar. Verificar datos/vacíos/errores/carga, administrador/profesional, persistencia, teclado, reflow a 320 px y breakpoints 767/768/991/992. Revisar cada módulo y formularios extensos en viewport de poca altura. Compilar y ejecutar regresión. No afirmar certificación WCAG por una revisión manual parcial. Sin cambios de negocio, servicios, relaciones, originales privados o caché. Ver cambios/CHG-0013.md para evidencia de esta entrega.
