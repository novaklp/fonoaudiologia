# Gestión Fono

Aplicación Laravel 12 + Livewire 3 + Tabler 1.7.5 + MySQL 8.4, sin Docker.

## Iniciar en Windows

Ejecutar iniciar.ps1 desde PowerShell. Inicia solo los servicios aislados del proyecto en 127.0.0.1:8088 (web) y 127.0.0.1:3308 (MySQL). No cambia Apache ni MariaDB de XAMPP.

Abrir http://127.0.0.1:8088. En el primer acceso se crea el administrador con nombre, correo y contraseña propios. No se incluyen credenciales predeterminadas.

Para detener los servicios de este proyecto, ejecutar detener.ps1.

## Fase 1

Inicio de sesión, roles administrador/profesional, configuración, altas y edición de clínicas, obras sociales, resoluciones y usuarios; auditoría inmutable; esquema del sistema completo y extensiones documentales. Navegación adaptable, manifiesto e ícono PWA.

Estado vigente: pacientes, autorizaciones, agenda, originales privados, registro de FC/NC totales, reemplazos con NC, presentaciones, cobros completos por lotes, recibos con seguimiento manual de entrega/confirmación, alertas y cartera PDF implementados. Informes de tratamiento privados disponibles. Comisiones normales y rendiciones disponibles. Anticipos/ajustes/agregados IOMA-particulares, correcciones de cobros, respaldos/restauración, otros reportes/Excel, OCR y asistente siguen pendientes. Consultar docs/CONTEXTO_ACTUAL.md; los apartados por entrega conservan antecedentes históricos.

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

Gestión de pacientes disponible en /pacientes: alta, edición, consulta, filtros y cambios de estado. Profesional consulta; administración modifica. Un DNI identifica una ficha única, con múltiples autorizaciones. Desde Pacientes → Autorizaciones se cargan datos manuales, se guardan pendientes o se validan, y se renuevan con nuevas fechas sin sobrescribir el registro anterior. Cada autorización mantiene su propia cobertura. Los cambios de ficha y autorizaciones tienen historial con fecha, usuario y valores anteriores. Adjuntos disponibles en Documentos; OCR pendiente; FC/NC totales y presentaciones disponibles en Facturas.

Para regenerar diccionario y DER desde MySQL: .runtime/php/php.exe tools/generate-context.php. Exporta solo metadatos. Para QA de navegador: tools/iniciar-qa.ps1 prepara fixtures exclusivamente en gestion_fono_validation con sesiones separadas; no ejecutarlo con una sesión de pruebas destructivas en curso.

## Horarios y agenda — CHG-0004
En Pacientes → Horarios se agrega una franja por día/sesión con duración de 30, 45 o 60 minutos y fechas de vigencia. Agenda muestra la semana de atención y permite filtrar por sede. El servidor bloquea superposiciones entre pacientes, incluso entre sedes, y admite turnos consecutivos. La agenda única corresponde a una sola profesional, confirmado por el usuario. Una versión futura para varios profesionales podrá reutilizar las reglas comunes, con asignación y disponibilidad independientes; esa variante no está implementada.

La autorización vinculada es opcional; cuando se utiliza debe estar validada y cubrir la vigencia. Si declara sesiones por semana se verifica su máximo; no se convierten cantidades mensuales. Editar/cancelar requiere motivo y conserva historia. La planificación no equivale a asistencia ni facturación.

Verificación actual: 83 pruebas / 578 aserciones en SQLite y MySQL, más concurrencia con dos procesos reales. tools/verify-agenda-concurrency.php solo permite gestion_fono_validation y debe ejecutarse tras preparar esa base, antes de QA, con el año 2040 libre. tools/seed-schedule-qa.php agrega exclusivamente pacientes ficticios a esa base. No ejecutar pruebas destructivas mientras se utiliza el servidor QA.

## Documentos privados — CHG-0007
Pacientes → Documentos permite adjuntar PDF, JPG y PNG hasta 10 MiB, filtrar y consultar con visor/descarga. Cada carga conserva el archivo original, fecha, autor, contexto y SHA-256. Administrador carga; profesional consulta y descarga.

Adjuntar autorización vincula el original a la autorización completa, sin repetirlo cada mes. Desde el detalle de una autorización, Archivos de la autorización abre sus respaldos. Los demás tipos requieren período YYYY-MM. Un adjunto no valida firmas/sesiones ni crea facturas contables. No hay borrado físico o sustitución destructiva.

La tabla técnica media de MediaLibrary conserva los nombres oficiales por excepción aprobada; el dominio mantiene prefijos. Discos documents y document_uploads bajo storage/app/private; no ejecutar storage:link para estos archivos. Las rutas del visor/descarga requieren sesión y verifican integridad, con caché deshabilitada. El visor PDF utiliza el navegador; también se puede abrir/descargar el original.

QA usa .runtime/qa-documents y .runtime/qa-document-uploads, separados de datos reales. tools/seed-document-qa.php solo crea fixtures en gestion_fono_validation. Verificación: 104 pruebas / 694 aserciones en SQLite y MySQL, build y QA de escritorio/celular. OCR sigue pendiente.

## Facturas y presentaciones — CHG-0008
Facturas permite registrar FC ya emitidas en ARCA, ambulatorias o institucionales, con datos reales, período, importes exactos y contexto histórico. Ingresar importes sin separadores de miles. Diferencias frente a arancel/autorización quedan como advertencias; no se inventan sesiones a partir de la agenda. Administración registra; profesional consulta.

Desde el detalle se conservan originales PDF/JPEG/PNG privados, se registra la presentación/respuesta del portal y una NC de anulación total ya emitida. La NC y la FC anulada quedan fuera de exigibles, sin borrarse. NC parciales, emisión/conexión ARCA y OCR siguen pendientes. Cobros completos y comisiones normales disponibles en sus módulos. Los movimientos contables previos no se revierten automáticamente.

Validación CHG-0008: 117 pruebas / 852 aserciones por motor SQLite/MySQL, compilación y QA en escritorio/celular con cuentas ficticias. Datos y adjuntos QA separados de la aplicación principal.

## Reemplazos respaldados por NC — CHG-0009
Desde una FC anulada por NC total, Vincular factura de reemplazo permite buscar una FC nueva ya registrada. Revisá la comparación, indicá el motivo y confirmá. Se conserva la anterior con su NC y sus archivos, y se puede navegar hacia la nueva y sus antecedentes. La anterior queda fuera de la cartera exigible; no se trasladan cobros ni comisiones. Administración vincula; profesional consulta.

No se sobreescriben vínculos existentes ni se permiten ciclos. Los reemplazos administrativos sin NC siguen sin habilitar, con consulta pendiente. Verificación: 127 pruebas / 936 aserciones por motor, prueba concurrente real MySQL, build/vistas y QA escritorio/celular.

## Comisiones y rendiciones normales
En Comisiones → Registrar rendición, administración selecciona la clínica y FC cobradas, carga base neta identificada por factura e importe final acordado, más importes manuales opcionales de IOMA y Particulares sumados al total de la hoja, revisa y confirma el pago externo completo. Mediante Anticipo / ajuste también registra anticipos y ajustes de saldo manuales con motivo obligatorio sobre facturas vigentes, sin compensaciones automáticas. Conserva referencia porcentual exacta y originales privados opcionales; profesional consulta/descarga.

## Reporte de cobros, comisiones y recibos
En Reporte de cobros se reúnen acreditaciones, facturas imputadas, comisiones registradas y situación de recibos. Filtros por fecha de acreditación y cobertura, totales de todas las coincidencias y PDF A4 horizontal. El neto/retenciones se muestran por lote; no se distribuyen por FC ni se estima deuda de comisiones. Consulta disponible para administración/profesional, con enlaces a los módulos fuente.

## Auditoría de comisiones por clínica — CHG-0029
En Auditoría comisiones se comparan por clínica las rendiciones pagadas y las facturas cobradas pendientes de comisión normal, con filtros por sede y fechas de rendición, subtotales exactos y PDF A4 horizontal. No prorratea retenciones ni estima pasivos sin acuerdo manual. Consulta y PDF disponibles para administración y profesional.

## Balanza mensual — CHG-0030
En Balanza mensual se consolida por período prestacional (`AAAA-MM`) lo cobrado frente a lo pendiente o en auditoría de las facturas vigentes, separando facturación ambulatoria y ETP institucional, con filtros y PDF A4 horizontal. Excluye NC, anuladas por NC y reemplazadas. Consulta y PDF disponibles para administración y profesional.

## Libro maestro Excel — CHG-0034
En Libro maestro Excel se exporta un archivo `.xlsx` consolidado de cinco hojas (`Resumen Ejecutivo`, `Universo Ambulatorio`, `Cobros y Lotes`, `Liquidaciones Clinicas` y `ETP Institucional`) con fórmulas reales de totales, formato moneda `$ #,##0.00` y filtros opcionales por período. Consulta y descarga disponibles para administración y profesional.
