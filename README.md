# Gestión Fono

Aplicación Laravel 12 + Livewire 3 + Tailwind + MySQL 8.4, sin Docker.

## Iniciar en Windows

Ejecutar iniciar.ps1 desde PowerShell. Inicia solo los servicios aislados del proyecto en 127.0.0.1:8088 (web) y 127.0.0.1:3308 (MySQL). No cambia Apache ni MariaDB de XAMPP.

Abrir http://127.0.0.1:8088. En el primer acceso se crea el administrador con nombre, correo y contraseña propios. No se incluyen credenciales predeterminadas.

Para detener los servicios de este proyecto, ejecutar detener.ps1.

## Fase 1

Inicio de sesión, roles administrador/profesional, configuración, altas y edición de clínicas, obras sociales, resoluciones y usuarios; auditoría inmutable; esquema del sistema completo y extensiones documentales. Navegación adaptable, manifiesto e ícono PWA.

Facturas, adjuntos/OCR, cobros, recibos, comisiones, reportes y asistente siguen pendientes. Pacientes se incorporó en CHG-0002 y autorizaciones manuales con historial en CHG-0003. Los paquetes para adjuntos y exportaciones están instalados: eso no significa que sus flujos estén implementados.

Los comprobantes se emiten fuera del sistema en ARCA. No se incluyen integraciones con ARCA, OCR, S3 ni Drive. No hay aranceles ni portales inventados.

## Verificar

- .runtime/php/php.exe artisan test
- npm run build
- .runtime/php/php.exe .runtime/composer.phar audit

Las pruebas automáticas usan SQLite en memoria; la migración también se verifica en MySQL real. No ejecutar migrate:fresh contra la base de uso diario.

La raíz Apache está bloqueada por .htaccess para proteger .env y .runtime. Se utiliza el servidor aislado con public como raíz. Un despliegue deberá configurar el DocumentRoot a public y PHP compatible.

Ver docs/DECISIONES_TECNICAS.md, docs/REQUISITOS_Y_ESTADO.md y docs/ESPECIFICACION_ORIGINAL.txt.


## Memoria y reglas permanentes

Leer AGENTS.md y docs/CONTEXTO_ACTUAL.md antes de modificar el sistema. El índice de arquitectura, entidades, DER, diccionario y cambios está en docs/INDICE.md. Cada entrega requiere análisis previo y auditoría posterior en docs/cambios.

Gestión de pacientes disponible en /pacientes: alta, edición, consulta, filtros y cambios de estado. Profesional consulta; administración modifica. Un DNI identifica una ficha única, con múltiples autorizaciones. Desde Pacientes → Autorizaciones se cargan datos manuales, se guardan pendientes o se validan, y se renuevan con nuevas fechas sin sobrescribir el registro anterior. Cada autorización mantiene su propia cobertura. Los cambios de ficha y autorizaciones tienen historial con fecha, usuario y valores anteriores. Adjuntos/OCR y comprobantes siguen pendientes.

Para regenerar diccionario y DER desde MySQL: .runtime/php/php.exe tools/generate-context.php. Exporta solo metadatos. Para QA de navegador: tools/iniciar-qa.ps1 prepara fixtures exclusivamente en gestion_fono_validation con sesiones separadas; no ejecutarlo con una sesión de pruebas destructivas en curso.
