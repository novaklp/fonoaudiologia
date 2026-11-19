# Validación de Fase 1 — 19/11/2026

## Entrega ejecutable
- Carpeta: C:\xampp\htdocs\fonoaudiologia.
- Acceso local: http://127.0.0.1:8088.
- Inicio: iniciar.ps1. Detención: detener.ps1.
- PHP 8.3.37, Laravel 12.73.0, Livewire 3.8.11, MySQL 8.4.13 LTS en 127.0.0.1:3308.
- Servicios portables privados en .runtime; no se modificó el PHP, Apache ni MariaDB originales de XAMPP.
- Laravel 12 fue seleccionado con autorización del usuario para usar una versión con soporte, conservando los paquetes pedidos. Requiere planificar actualización antes de febrero de 2027.

## Implementado
- Creación inicial de administrador, accesible solo por loopback y deshabilitada al existir un usuario.
- Inicio y cierre de sesión, contraseñas con hash, limitación de intentos y usuarios activos/inactivos.
- Roles administrador y profesional. Configuración y catálogos restringidos a administradores, con autorización en cada acción.
- Alta, consulta, búsqueda y edición de clínicas, obras sociales, resoluciones y usuarios.
- Impedimento de desactivar o degradar al último administrador activo.
- Configuración fiscal, profesional y preferencias globales. Los destinos externos de respaldo se muestran como integraciones pendientes.
- Auditoría transaccional de altas y cambios; contraseñas excluidas; triggers impiden UPDATE y DELETE de eventos.
- Esquema y modelos de las entidades solicitadas; extensiones de autorizaciones y documentos por período.
- Claves foráneas restrictivas, importes y porcentajes DECIMAL; clave de comprobante por tipo, punto de venta y número.
- Índices de comisión normal por paciente/período y por factura; anticipos y ajustes no consumen ese índice.
- Diseño adaptable, barra inferior móvil, menú lateral colapsable, formularios con foco contenido y errores de validación.
- Manifiesto PWA, iconos PNG 192/512 y service worker sin almacenamiento de datos sensibles. No se ofrece uso sin conexión.

## Comprobaciones realizadas
- Suite SQLite en memoria: 28 pruebas aprobadas, 278 aserciones.
- Suite MySQL real, base gestion_fono_validation: 28 pruebas aprobadas, 278 aserciones.
- Cobertura: acceso, contraseña, limitación de intentos, permisos, usuario deshabilitado, administrador inicial y último administrador, alta y edición, preservación de contraseña, auditoría, reglas de recibos, idempotencia de seeders, prefijos, decimales, claves foráneas y unicidad de comprobantes/comisiones.
- npm run build: correcto.
- artisan view:cache: correcto.
- Composer audit: sin avisos de vulnerabilidad.
- npm audit: sin vulnerabilidades.
- Navegador Playwright: ingreso con cuenta ficticia, tablero, alta real de clínica ficticia, formularios y vista móvil de 390 x 844.
- Vista móvil comprobada sin desborde horizontal (ancho de página y viewport: 390 px).
- Consola del navegador: sin errores ni advertencias en el recorrido comprobado.
- Instancia temporal de pruebas en puerto 8090 detenida al terminar.
- Base principal comprobada: 0 usuarios, 5 sedes, 0 pacientes y 0 facturas. Los datos de validación se mantuvieron separados.

## Límites de esta entrega
No están implementados los flujos de pacientes, autorizaciones, adjuntos, facturas/NC, presentaciones, cobros, conciliación, recibos, liquidación de comisiones, reportes ni IA. Sus tablas y algunos controles estructurales están preparados; los paquetes de adjuntos y exportación están instalados. Esto no equivale a tener implementados esos módulos.

Las facturas se emitirán en ARCA y se cargarán después al sistema, según decisión del usuario. No se crearon integraciones externas ni se inventaron datos fiscales, aranceles o portales.

El espacio de C: es limitado: tras retirar los instaladores extraídos y símbolos de depuración del proyecto, quedaba aproximadamente 1 GB libre. No se eliminaron archivos personales ni de otros proyectos.

## Repetir validación
- .runtime/php/php.exe artisan test
- .runtime/php/php.exe vendor/bin/phpunit -c phpunit.mysql.xml
- npm run build
- .runtime/php/php.exe .runtime/composer.phar audit
- npm audit

phpunit.mysql.xml fuerza la base gestion_fono_validation; no usar la base principal para pruebas destructivas de migración.
