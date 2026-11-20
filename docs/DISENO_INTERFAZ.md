# Interfaz compartida de Gestión Fono

CHG-0010 · 19/11/2026. Referencia para mantener la unidad visual de todas las vistas.

## Stack y activos
Laravel Blade + Livewire 3 + Tailwind CSS 3 y componentes propios compartidos. Sin incorporar Bootstrap ni migrar Tailwind para un cambio visual. Alpine de Livewire controla el menú móvil y el foco. No agregar una segunda instancia de Alpine.

Lucide se distribuye como subconjunto de SVG locales originales en resources/icons/lucide, revisión 742ea78395b4122e13fd46743caba5140f47fb66. SOURCE.md y LICENSE conservan procedencia y licencias ISC/Feather MIT. x-icon acepta únicamente nombres de una lista cerrada; no admite rutas del usuario. Los íconos decorativos no agregan texto a lectores de pantalla. Sin CDN, fuente remota ni ejecución de código de íconos en el navegador.

## Criterios visuales
Fondo #f8fafc; superficies blancas; texto #1e293b; secundario #64748b; borde #e2e8f0; acento #2563eb. Los estados de éxito y advertencia usan verde/ámbar con texto explicativo. No depender exclusivamente del color. Radios de 6–8 px, sombras discretas y tipografía de sistema. Botones y campos con tamaño de texto 13 px; encabezados de página 24–26 px. Espaciados y densidad se mantienen por clases compartidas, sin estilos aislados por módulo.

Los tokens --accent y --accent-soft sustituyen nombres ligados al verde anterior. resources/css/app.css conserva la API de clases de los módulos, con reglas legibles y sin declaraciones del mismo selector/condición sobrescritas posteriormente. Revisar cascada y breakpoints al modificarla.

## Componentes y navegación
components/layouts/app: sidebar de 224 px, barra de usuario, área de contenido y pie. Contraer conserva títulos y nombres accesibles. x-navigation es la única definición del menú completo y aplica los permisos del servidor; indica la sección activa también en subrutas de pacientes. En pantallas de hasta 760 px se usa barra inferior y Más abre el mismo menú completo en diálogo con foco retenido, Escape y retorno del foco. Al pasar a escritorio se cierra el panel móvil para evitar dejar la página inerte.

components/layouts/guest: acceso centrado con marca y formulario, sin ilustración ni bloque promocional. components/form-field, panel, table-toolbar, btn, badge, form-grid, form-actions, detail-grid e historial siguen siendo compartidos. Los diálogos existentes preservan x-trap.inert.noscroll y validación de Livewire. No copiar reglas de negocio ni crear controles simulados para completar el diseño.

Las tablas se mantienen compactas en escritorio y muestran filas como tarjetas rotuladas en celular. Conservar data-label en cada celda y cabeceras de tabla. Las acciones se distribuyen en varias líneas cuando sea necesario. Los nombres y datos extensos pueden envolver; evitar recortes que oculten información clínica o contable.

## Inicio y PWA
Inicio presenta los cuatro contadores existentes con consultas reales y accesos a pacientes, agenda, facturas y configuración según permisos. Los módulos pendientes están identificados como no habilitados. No presentar cobros ni reportes ficticios. El tema y los íconos SVG/PNG de la PWA comparten el acento; tools/generar-iconos.php regenera los tamaños PNG desde el símbolo definido en código. El service worker continúa sin guardar pantallas o archivos privados.

## Auditoría de próximos cambios
Registrar impacto antes de editar. Revisar estados con datos/vacíos/errores/carga y permisos de administración/profesional, con teclado, escritorio y anchos móviles 390/360. Verificar navegación, diálogos, scroll, persistencia y consola. Ejecutar build y pruebas de regresión pertinentes; actualizar el contexto y el registro CHG. Capturas locales de esta entrega: output/playwright/ui-antes-*.png y ui-despues-*.png (QA ficticio, fuera de Git).


CHG-0012 incorpora Cobros al menú compartido y al inicio. Reutiliza tablas, tarjetas móviles, diálogos, botones, formulario, historial y visor privado. Las únicas clases adicionales collection-* organizan las filas de distribución y los originales, conservando tokens y breakpoints existentes.
