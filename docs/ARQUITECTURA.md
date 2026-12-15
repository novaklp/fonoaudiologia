# Estructura del sistema

## Alcance de ejecución
Aplicación monolítica Laravel con Livewire. El navegador envía formularios y acciones a Laravel; las autorizaciones y validaciones se ejecutan en servidor. Los servicios realizan mutaciones dentro de DB::transaction; el mismo commit guarda datos y auditoría. Eloquent accede a MySQL por PDO. No hay backend separado ni API pública habilitada.

```mermaid
flowchart LR
    Usuario[Administrador o profesional] --> Navegador[Interfaz Blade / Livewire / Alpine]
    Navegador --> Rutas[Rutas y sesión]
    Rutas --> Acceso[Autenticación / cuenta activa / Gate y Policies]
    Acceso --> Componentes[Componentes Livewire y validación]
    Componentes --> Servicios[Servicios de dominio]
    Servicios --> Transaccion[Transacción de datos y auditoría]
    Transaccion --> Modelos[Modelos Eloquent]
    Modelos --> Base[(MySQL propio)]
    Componentes --> Vistas[Vistas con layout y estilos compartidos]
    Vistas --> Navegador
```

## Directorios y responsabilidades
| Ruta | Responsabilidad |
|---|---|
| routes/web.php | Entradas autenticadas, nombres y middleware |
| app/Livewire | Estado de pantalla, entradas validadas, acciones y render |
| app/Policies y AppServiceProvider | Permisos por acción y rol |
| app/Services | Reglas de dominio, bloqueo, transacciones y auditoría |
| app/Models | Tablas, claves prefijadas, casts y relaciones |
| database/migrations | Evolución versionada del esquema |
| database/seeders | Solo datos iniciales confirmados; nunca datos personales reales |
| resources/views/components/layouts | Estructura visual única de la aplicación y acceso |
| resources/views/components | Elementos reutilizables de formularios y presentación |
| resources/css/app.css | Tokens, componentes visuales y comportamiento adaptable |
| tests/Feature | Circuitos funcionales, autorizaciones y restricciones de datos |
| docs | Memoria, arquitectura, relaciones, impacto y resultados de verificación |
| .runtime | PHP, Composer, MySQL, secretos locales y herramientas; privado e ignorado por Git |

## Estado de los módulos (actualizado a CHG-0044)
- **Implementados y verificados**: acceso y setup inicial, roles (`admin`/`profesional`), configuración, catálogos (clínicas, obras sociales con 4 canales y requisitos documentales configurables, resoluciones arancelarias, usuarios), pacientes (con DNI 7–9 dígitos y baja con cancelación automática de agenda), autorizaciones manuales y guiadas, agenda única semanal, documentos privados por período, facturación externa (wizard 3 pasos, NC totales, presentaciones, reemplazos tras NC total y carga rápida inline de autorización), verificación documental híbrida (`smalot/pdfparser` + Gemini API opcional), cobros completos por lotes y desimputación auditada, tareas/adjuntos/entrega/confirmación/reapertura inmutable de recibos, comisiones normales + agregados manuales IOMA/Particulares + anticipos y ajustes manuales con motivo, alertas de saltos cronológicos y los 5 reportes completos (Libro Maestro `.xlsx` #1, Reporte de cobros #2, Auditoría de comisiones #3, Cartera pendiente #4 y Balanza mensual #5).
- **Pendientes / reservados**: auditoría de validaciones restante en CRUDs secundarios (Clínicas, Resoluciones, Usuarios, Agenda, Cobros, Recibos, Comisiones), rediseño estético global posterior a validaciones, retiro de precarga temporal `CHG-0033`, respaldos/restauración + preparación de Hostinger, notificaciones persistidas (`notificaciones_sistema`) y asistente de IA (`ia_conversaciones`/`ia_mensajes`).
- **Referencias cruzadas**: ver `ESTRUCTURA_SISTEMA.md` para el mapa completo de rutas/clases/permisos, `ESTANDARES_BACKEND.md` para reglas de arquitectura backend y `ESTANDARES_FRONTEND_Y_CRUD.md` para el sistema de diseño y plantilla de vistas CRUD. Los apartados por CHG al pie conservan antecedentes de implementación.

## Dependencias e invariantes
- Sede y obra social deben existir antes de asignar un paciente. La interfaz muestra opciones reales y el servidor valida FK.
- La ficha del paciente es contexto actual. Las autorizaciones validadas guardan contexto propio y las futuras facturas deberán hacerlo también y no deben actualizarse en cascada por cambios de la ficha.
- Cambiar un porcentaje de clínica no debe recalcular liquidaciones ya confirmadas. La implementación contable debe conservar las bases históricas antes de habilitarla.
- El rol profesional no adquiere permisos contables/configuración por poder consultar pacientes. Cada mutación requiere permiso explícito del servidor.
- La auditoría no sustituye al historial documental; ambos se preservan por separado.
- Las vistas pendientes no representan funciones implementadas.

## Entorno y verificación
PHP y MySQL portables no modifican XAMPP. La aplicación principal usa gestion_fono. Las pruebas usan SQLite en memoria y gestion_fono_validation. El servidor QA debe separar sus cookies/sesiones/caché para que las pruebas no invaliden sesiones reales. PWA con red obligatoria; no almacena historias ni documentos sin conexión.



## Entradas canónicas
La autenticación activa está en `routes/web.php`, `app/Livewire/Login.php` y `app/Livewire/Setup.php`; las vistas activas usan `resources/views/components/layouts/app.blade.php` y `guest.blade.php`. El scaffolding residual de Breeze/Volt (`routes/auth.php`, `App\Models\User` y vistas sin uso) fue retirado en `CHG-0036`; nunca habilitar registro público ni reintroducir esas vistas.

## Autorizaciones e historia
PatientAuthorizations utiliza AuthorizationService y AuthorizationPolicy. Cada paciente tiene múltiples autorizaciones; aut_renueva_id enlaza una renovación con su antecedente. Datos cargados y confirmados se separan. La validación captura paciente, DNI, cobertura y afiliado; las correcciones auditadas exigen motivo. HistoryPresenter y audit-timeline muestran cambios de ficha/autorización con fecha y actor. La cobertura actual de la ficha no se propaga a autorizaciones anteriores. El servicio usa bloqueo y huella de versión para evitar sobrescrituras desde formularios desactualizados.

## Agenda y concurrencia
ScheduleDirectory ofrece la agenda por semana y las franjas de un paciente usando ScheduleService/SchedulePolicy. WeeklyScheduleRules calcula coincidencias reales de días dentro de vigencias y máximos por semana ISO sin conversión mensual. AgendaLock bloquea una fila interna estable antes de validar y escribir, incluso cuando la consulta de conflictos está vacía. AuthorizationService adquiere el mismo bloqueo antes del paciente y verifica que cambios de vigencia/validación/frecuencia no invaliden horarios vinculados. Toda escritura guarda auditoría en la misma transacción.

El alcance implementado es una agenda única entre sedes para una sola profesional, confirmado por el usuario en CHG-0005. Horas civiles de Buenos Aires y duraciones enteras. Edición conserva versiones en auditoría, cancelación libera la reserva completa y el cierre por fecha conserva la franja anterior al reducir su vigencia. No hay turnos excepcionales ni asistencias automáticas.

## Reutilización futura con varios profesionales
Las reglas de vigencias, intervalos, duración, frecuencia y auditoría están separadas de la pantalla en servicios reutilizables. La variante futura deberá asociar cada franja a un profesional, comprobar su disponibilidad y evitar que el mismo paciente tenga turnos simultáneos entre agendas. La pertenencia de usuarios, permisos, sedes y recursos compartidos deberá definirse para esa variante; no se deduce de los roles de acceso actuales. Esta extensión no está implementada ni requiere cambiar el esquema del sistema individual ahora.

## Documentos privados — CHG-0007
DocumentDirectory utiliza DocumentService, DocumentPolicy y el validador de CHG-0006. DocumentoPeriodo implementa HasMedia; PrivateMedia dirige sus URLs a un controlador autenticado. PrivateDocumentPathGenerator asigna un directorio UUID por carga. La tabla técnica media conserva su esquema oficial por aprobación del usuario, sin modificar los prefijos del dominio.

Un original de autorización tiene doc_periodo nulo y doc_aut_id del mismo paciente. Otros documentos se identifican por mes. La consulta por período incluye originales de autorizaciones cuya vigencia cubre ese mes, sin duplicar archivos. doc_contexto conserva los datos registrados al cargar; no cambia por editar el paciente o la cobertura.

Los discos documents y document_uploads son privados y no sirven enlaces públicos. Documento/media/auditoría se guardan juntos; ante excepciones se compensa exclusivamente el directorio UUID elegido antes de escribir. No hay reintento SQL automático con escrituras de archivos. doc_carga_id impide duplicar una solicitud repetida. No hay actualización ni eliminación de originales por interfaz.

DocumentFileController comprueba relación paciente/documento, permisos, existencia y SHA-256 antes de responder. Las respuestas son privadas y sin caché. El visor PDF depende del soporte del navegador; abrir/descargar original permanece disponible. QA tiene discos temporales/originales aislados de producción. OCR y generación de asistencias/facturas no forman parte de este circuito.

## Comprobantes externos — CHG-0008
InvoiceDirectory utiliza InvoiceData, InvoiceService e InvoicePolicy. Facturas C emitidas en ARCA se registran con datos explícitos y contexto histórico; no se emiten comprobantes desde la aplicación. ExactDecimal valida/canoniza/representa importes sin float. La comparación aritmética usa BigDecimal ya disponible en las dependencias de Laravel; no redondea ni modifica el importe real. Diferencias con resolución/autorización generan advertencias, según decisión del usuario. No convierte semanas a meses ni interpreta firmas o asistencia.

NC total: fac_nc_de_id referencia una sola FC con unicidad. El servicio bloquea la FC, crea NC con importe total conservado y cambia su estado a anulada_nc con auditoría atómica. El scope exigibles incluye exclusivamente FC activas sin reemplazo. No hay NC parcial ni reversiones de cobros/comisiones: movimientos previos requieren revisión. CHG-0009 agrega vínculos de reemplazo con NC total previa.

Presentaciones son eventos conservados, con fecha local guardada en UTC. La última novedad actualiza estado a presentada/observada/aprobada. Una huella normalizada incluye atributos y último ID de presentación: detecta novedades aun sin cambio de estado. Bloqueo serializa el guardado. No se envían correos ni se accede a portales.

Factura también implementa MediaLibrary: InvoiceAttachmentService conserva múltiples originales PDF/JPEG/PNG privados para FC/NC/institucionales, UUID/hash/autor/token, transacción de metadatos/auditoría y compensación por directorio ante error. InvoiceFileController valida pertenencia, permiso e integridad y responde private/no-store. PrivateMedia produce la ruta autenticada según el propietario. Los documentos mensuales de paciente pueden vincularse como respaldo adicional sin modificar sus originales.

## Reemplazos con NC total — CHG-0009
InvoiceReplacementService vincula dos FC registradas tras comparación explícita, motivo y confirmación. Campos fac_reemplazo_motivo/at/usu_id complementan la FK existente. Factura.reemplazaA muestra antecedentes inversos y reemplazada_por el destino; las cadenas se consultan por navegación sin expandir recursivamente todo el grafo. No se recalculan ni copian importes/documentos/contextos.

La fila interna facturas_reemplazo_mutex se bloquea antes de cualquier lectura de la transacción. Protege también ciclos formados por operaciones sobre pares de filas disjuntos. Filas origen/destino se bloquean en orden de ID; una huella de versiones contempla atributos y último evento de presentación de cada FC. Validaciones rechazan autorreferencias, NC como destino/origen, ciclos, vínculos ya establecidos e inconsistencias del respaldo total. El origen con movimientos contables requiere revisión, sin transferencia automática. Dos eventos de auditoría y el enlace/estado se confirman juntos.

El caso implementado exige origen previamente anulado mediante NC total registrada. La consulta sobre una extensión administrativa sin NC sigue pendiente. No hay conexión o emisión ARCA ni reversión bancaria. El usuario profesional solo consulta; todas las acciones de revisión/guardado requieren autorización administrativa.

## Interfaz de gestión — CHG-0010
Layouts activos de Blade, x-navigation y x-icon centralizan navegación y lenguaje visual sobre Tailwind/Livewire existentes. SVG Lucide locales con revisión fijada, lista cerrada y licencias conservadas. Menú móvil completo con los mismos permisos; diálogo con foco/Escape y cierre al ampliar viewport. CSS compartido neutral, un acento azul, tablas compactas/tarjetas móviles y acceso simplificado. Inicio conserva contadores reales y distingue módulos pendientes. Ver DISENO_INTERFAZ.md. Sin cambios de servicios, esquema, relaciones, autenticación o caché de datos privados.


## Cobros e imputaciones — CHG-0012
CollectionDirectory/CollectionService/CollectionPolicy implementan registro e imputación de acreditaciones. Cada suma monetaria se calcula con centavos enteros validados por ExactDecimal; entradas y persistencia son cadenas DECIMAL. El bloqueo interno cobros_mutex serializa tokens y distribución; cabecera y FC ordenadas se bloquean dentro de la transacción. Cada asignación tiene auditoría y contexto propio; una falla revierte distribución y estados. NC/reemplazos comparten bloqueo de FC y sus validaciones de movimientos.

Cabeceras y distribuciones se agregan, no se sobrescriben. El token de registro es único; el de distribución identifica un lote atómico y tiene unicidad por factura. Reintentos iguales del mismo actor se devuelven sin duplicar; otros datos/actores/cobros se rechazan. JSON de entrada se compara tras normalizar el orden, necesario para MySQL. CHG-0015 sustituye la admisión de parciales: el servicio calcula el importe completo de cada FC, rechaza pagos previos y cualquier importe enviado distinto del total. Admite fondos bancarios pendientes de asignación; no calcula tasas ni redondea diferencias.

CollectionAttachmentService y CollectionFileController reutilizan el almacenamiento privado aprobado. PrivateMedia enruta originales según su modelo, con comprobación de pertenencia/hash/permisos. No hay reintentos SQL alrededor de copias de archivos. Fecha/hora de acreditación UTC y fecha local coexistentes; metadatos nuevos son nulos para filas anteriores, sin inventar horarios o historial. Se conserva configuración/plazo de cobertura como antecedente para futuros recibos; no ejecuta ese módulo aún.

## Framework de interfaz — CHG-0013
Tabler 1.7.5 local por Vite sustituye Tailwind en las vistas activas. Componentes Bootstrap del framework y paginación Bootstrap Five; Alpine/Livewire conservan interacción, sin JS duplicado de Bootstrap. Layout y componentes de formulario compartidos; nombres app-dialog/app-backdrop evitan colisiones. Sidebar responsive desde 992 px, tablas como registros bajo 768 px y scroll interno accesible para tablas amplias. Sin modificación de entidades, relaciones, servicios ni esquema físico. DISENO_INTERFAZ.md documenta composición y verificación.

## Consulta del plazo de recibo — CHG-0014
ReceiptDeadline y x-receipt-deadline realizan cálculo de lectura en el detalle de Cobros. Únicas entradas: snapshot cob_contexto.requiere_recibo/plazo_recibo_horas y cob_acreditado_at; aritmética UTC inmutable, presentación local. No fallback al catálogo actual ni fecha sin hora. No cambia entidades, relaciones, movimientos, auditoría ni esquema. Cola/entrega/generación de recibos pendientes de las decisiones indicadas en el contexto.

## Layout y cobros completos — CHG-0015
Shell Grid de 232/80 px y minmax(0,1fr), sidebar sticky con scroll propio, sin márgenes de compensación. Gutter estable de scrollbar y contenido sin máximo que desalineaba barras en ultraancho; padding común 32/24/16. Encabezados envuelven texto largo y acciones, filtros usan grilla compartida y 4 filtros forman filas 2×2 o 4×1 según ancho.

CollectionDirectory envía IDs seleccionados, CollectionService obtiene importes completos dentro de la transacción y compara cualquier importe explícito heredado. Prevalida todo el lote antes de escribir, preserva locks y auditorías. Saldos insuficientes no fraccionan FC; imputaciones anteriores bloquean nuevas asignaciones. UI sin importe editable, resumen, controles deshabilitados mientras guarda y errores anidados visibles. Sin cambios de tablas ni relaciones.

## Alertas de cobro — CHG-0016
`SaltoCronologicoService` deriva alertas al consultar facturas e imputaciones; `/alertas` usa `CollectionAlerts`, paginación y referencias cargadas en lote. Inicio muestra el total y Facturas identifica las filas afectadas. Reutiliza InvoicePolicy y middleware de cuenta activa. No modifica saldos ni utiliza colas, emails o notificaciones persistidas. Se comparan períodos de prestación del mismo paciente entre coberturas históricas.

## Tareas de recibos — CHG-0017
CollectionService invoca ReceiptTaskService tras guardar la nueva imputación completa y el estado cobrada, dentro de la misma transacción. Se comparte cobros_mutex y bloqueo de banco/FC; la tarea y auditoría revierten con el pago ante fallo. Reintento idéntico y unicidad física del par cobro/factura evitan duplicados. ReceiptDeadline interpreta solo el snapshot bancario y su hora real; plazo nulo significa revisar, no completar por catálogo.

ReceiptDirectory/ReceiptPolicy ofrecen /recibos para admin/profesional: filtros, detalle, historial y navegación a FC/acreditación. Cobros acepta ?acreditacion=ID y enlaza a tareas filtradas por ?cobro=ID. No crea tareas al leer ni incorpora pagos antiguos automáticamente. La creación usa estado sin_solicitud y no finge solicitud, emisión, envío o confirmación. Origen del recibo continúa consultado; entrega/adjuntos aún no habilitados.

## Entrega por obra social — CHG-0018
El catálogo permite canal portal/email, destino específico e instrucciones. CatalogService valida canal y correspondencia del destino en servidor; no se exige inventar un destino faltante. CollectionService conserva los tres valores bajo cob_contexto al acreditar, junto con requisito y plazo. x-receipt-delivery muestra esa copia en Cobros y Recibos sin fallback al catálogo. Catálogo administrativo y consulta por los roles existentes; no hay llamadas externas ni generación/carga Word en esta entrega.

## Originales de recibos — CHG-0019
ReciboCobro utiliza MediaLibrary/PrivateMedia con la excepción técnica ya aprobada. ReceiptAttachmentService valida permiso attach por tarea, DOCX o formatos previos, token/hash/actor/nombre y bloqueo de tarea. Media y auditoría se guardan en transacción sin reintento de archivos; fallo compensa solo la nueva carpeta UUID. No se tocan estado, plazo, envío, factura ni cobro. ReceiptDirectory carga originales en lote para el detalle y conserva el mismo modal/formulario compartido.

ReceiptUploadValidator comprueba el paquete Word DOCX sin extracción, macros, DTD/entidades o relación principal externa, con máximo de 10 MiB de archivo y 50 MiB de contenido declarado descomprimido. Usa copia temporal privada de nombre corto para compatibilidad libzip/Windows; se elimina siempre. No inspecciona ni certifica el contenido contable. DocumentUploadValidator sigue restringido a PDF/JPEG/PNG para los demás módulos. El filtro temporal privado Livewire admite DOCX/ZIP para transportar el contenedor; ningún ZIP arbitrario se convierte en original admitido.

ReceiptFileController comprueba sesión/cuenta activa, permiso de consulta, pertenencia, colección/disco/MIME e integridad SHA-256. DOCX siempre descarga; PDF/imagen permiten consulta o descarga. Headers private/no-store/nosniff; no URL pública/temporal ni vista HTML de Word. Sin nuevos campos ni tablas.

## Cartera y PDF — CHG-0020
PortfolioService autoriza InvoicePolicy.viewAny, valida cuatro filtros y proyecta FC exigibles con saldo bruto menos imputaciones. Una consulta de filas filtradas alimenta resumen, grupos y paginación en memoria (12 por página); no mezcla totales por página ni usa efectivo bancario sin imputar. Conversión de cada DECIMAL de dos posiciones a centavos, agregados BigInteger y formato sin float. SaltoCronologicoService calcula las alertas existentes en lote. Contexto clínico/contable histórico; portal/email actuales del catálogo, validados y rotulados.

PortfolioDirectory reutiliza layout, filtros, tarjetas y tabla móvil Tabler. PortfolioPdfController usa el mismo servicio y filtros; Dompdf local A4 horizontal, tabla fija/encabezado repetido, filas indivisibles, encabezado de grupo unido a la primera fila y pie Página X de Y. Enlaces HTTP(S)/mailto seguros, datos escapados con quiebre de tokens largos. Generación en memoria, sin PHP/JS/recursos remotos, respuesta privada no-store. No escribe archivos de dominio, auditorías ficticias ni notificaciones.

## Bandeja de recibos — CHG-0021
ReceiptQueueService proporciona summary(), query(term,at), classify(receipt,at) e instant(). Resumen en una consulta agregada de tareas sin_solicitud/solicitado, dividido por fecha límite pasada/vigente/NULL. Misma precisión de segundos y criterio en SQL/Blade, con instante capturado por render. La bandeja de Inicio es derivada y no toca notificaciones_sistema ni auditoría; los datos conservados de tareas no se recalculan por catálogo.

ReceiptDirectory valida filtros antes de consultar y muestra cero resultados/error en parámetros inválidos. Url plazo/estado conserva navegación/recarga, limpiar reinicia filtros/errores/página. Mensajes nombran el filtro inválido. Mantiene autorización de consulta y detalle/adjuntos privados sin ampliar permisos. x-receipt-task-term utiliza el clasificador compartido y el instante del render. No hay envío/confirmación automática.


## CHG-0025 — seguimiento de presentación e informes
InvoiceService valida Enviada/Recibida y las conserva en Presentacion; ambas mapean FC a presentada. Versión/bloqueo/auditoría existentes. InvoiceDirectory conserva canal/destino/estado anteriores y muestra última novedad por relación ofMany de fecha/ID cargada en lote. Canal usa select reactivo opcional del componente compartido; ayuda operativa y navegación a Documentos sin envío remoto. DocumentService agrega tipo informe al circuito privado por período. Migración incremental amplía enums y bloquea reversión con valores nuevos presentes. No nuevas relaciones físicas ni reglas contables.


## CHG-0026 — registro de entrega de recibos
ReceiptTrackingService autoriza track por tarea, valida canal/destino/fecha y vínculo FC-cobro, bloquea el recibo y compara versión (atributos más último evento). UUID único identifica operación; reintento idéntico del mismo actor devuelve evento sin auditoría duplicada. ReciboEvento y resumen ReciboCobro se guardan con auditoría en una transacción sin archivos. Evento inmutable protegido por triggers; rollback de tabla solo vacía. ReceiptDirectory ofrece formulario e historia paginada con actor. Se conservan adjuntos opcionales y snapshot de cobertura; ReceiptQueueService retira enviado/confirmado de pendientes. Sin integración de correo/portal ni cambios contables.


## CHG-0027 — comisiones normales y rendiciones
CommissionDirectory ofrece /comisiones, selección de FC cobradas por clínica, bases netas/finales manuales, revisión explícita, rendición, historia y originales privados. CommissionService valida fuente histórica, pago completo, clínica/cobertura, fecha y duplicados; usa cobros_mutex compartido, bloqueo de clínica/FC ordenadas y transacción con auditoría de detalles/cabecera. UUID/actor/entrada canónica permiten reintento idéntico; versión de fuentes e importes evita formularios obsoletos. Referencia BigDecimal exacta sin redondeo, final manual positivo registrado íntegro, sumas en centavos sin float.

La suma de bases conocidas/nuevas de una acreditación no supera su neto; cada base no supera el bruto de su FC. No se prorratea ni asigna sobrante. Ante bases desconocidas o anticipos/ajustes se bloquea para revisión. Conserva unicidad normal factura y paciente/período, institucional sin paciente ficticio. FC/cobros inalterados. Campos Livewire de recurso/selección/token/revisión Locked; entrada permitida explícita, validación y autorización en servidor en cada acción. Administración registra/adjunta; profesional consulta/descarga; sin edición/borrado destructivo.

Migración incremental agrega contexto/actor/token a cabecera e imputación/base/porcentaje/contexto a detalle, nullable para historia previa; FK restrict e índice UUID. Rollback solo sin contexto nuevo. CommissionAttachmentService aplica MediaLibrary privado con compensación y auditoría; CommissionFileController valida pertenencia/integridad y descarga private/no-store. Anticipos/ajustes/agregados IOMA-particulares continúan pendientes por alcance confirmado.

## CHG-0028 — reporte de cobros, comisiones y recibos
CollectionReportService consulta acreditaciones con imputaciones/FC, recibos y comisiones/rendiciones dentro de una transacción de lectura. Filtros validados por fecha civil de acreditación (hasta inclusivo mediante día siguiente exclusivo) y cobertura; orden descendente fecha/hora/ID. Totales bancarios una vez por cabecera; comisiones normales pagadas una vez por com_id aunque una FC histórica tenga varias imputaciones. Cadenas/BigInteger y centavos exactos, sin float ni prorrateo. No cuantifica pasivo ni calcula comisión pendiente sin final acordado.

CollectionReport pagina seis acreditaciones por página a partir de la misma proyección que genera todos los totales. Filtros URL persistentes y PDF por los mismos parámetros; errores no se convierten en consulta sin filtro. Autoriza policies de los cuatro dominios en servidor, además de sesión/cuenta activa. Enlaces a módulos fuente y acceso desde menú/Inicio. CollectionReportPdfController usa Dompdf local A4 horizontal con recursos remotos/PHP/JS deshabilitados, texto escapado/quebrado, encabezado repetido y página X de Y; respuesta privada no-store. Sin archivos de dominio, escrituras, cambios de estados, nuevos permisos ni migraciones. Lectura completa en memoria como cartera; grandes volúmenes requieren futura evaluación.

## CHG-0029 — auditoría de comisiones por clínica
CommissionReportService consulta en transacción de solo lectura clínicas, rendiciones pagadas (`LiquidacionClinica` + `ComisionDetalle`) y FC cobradas pendientes (`CommissionService::pendingQuery` + `candidate`), autorizando `LiquidacionClinica`, `Factura` y `CobroBancario`. Filtros por clínica y fecha de rendición con límite superior exclusivo al día siguiente para compatibilidad SQLite/MySQL; totales exactos con `BigInteger` en centavos sin `float` ni prorrateo de pasivo.

CommissionReport (`/reportes/comisiones`) conserva filtros URL persistentes (`clinica`, `desde`, `hasta`), bloquea la descarga PDF ante filtros inválidos sin caer a mostrar todo y enlaza a rendiciones, facturas y acreditaciones. CommissionReportPdfController (`/reportes/comisiones/pdf`) genera PDF A4 horizontal con Dompdf local seguro (`private, no-store, nosniff`). Sin migraciones ni escrituras de dominio.

## CHG-0030 — balanza mensual
MonthlyBalanceService consulta en transacción de solo lectura facturas `FC` vigentes (`emitida`, `presentada`, `observada`, `aprobada`, `cobrada`, sin reemplazo) con sus imputaciones, autorizando `Factura` y `CobroBancario`. Agrupa por `fac_periodo` descendente separando Ambulatorio de ETP Institucional, y Cobrado (`min(bruto, imputado)`) de En auditoría/pendiente (`max(0, bruto - imputado)` en estados exigibles), en centavos exactos (`BigInteger`). MonthlyBalanceReport (`/reportes/balanza`) aplica filtros URL (`desde`, `hasta`, `cobertura`, `clinica`), bloquea PDF ante errores y enlaza a `/cartera?periodo=YYYY-MM`. MonthlyBalancePdfController (`/reportes/balanza/pdf`) genera PDF A4 horizontal seguro con Dompdf (`private, no-store, nosniff`). Sin migraciones ni escrituras.

## CHG-0032 — IOMA/Particulares, anticipos y ajustes de saldo en comisiones
CommissionService admite importes manuales opcionales `ioma` y `private` (`>= 0.00`) en rendiciones normales y especiales, sumados en centavos exactos al `liq_monto_entregado`. Además incorpora `specialInvoicesQuery()`, `previewSpecial()` y `registerSpecial()` para registrar movimientos `anticipada` (`> 0`) y `ajuste_saldo` (`>= 0`) con motivo obligatorio (`min:5`) sobre facturas `FC` vigentes de la clínica, bajo `cobros_mutex`, `lockForUpdate()`, control de versión, idempotencia UUID/actor/entrada y auditoría atómica, sin compensación automática ni migraciones. CommissionDirectory integra el modal `+ Anticipo / ajuste` con propiedades `#[Locked]`.

## CHG-0034 — libro maestro consolidado Excel
MasterWorkbookService consulta en transacción de solo lectura facturas vigentes (ambulatorias y ETP institucional), cobros bancarios y liquidaciones a clínicas, autorizando `Factura`, `CobroBancario`, `LiquidacionClinica` y `ReciboCobro`. Genera un `.xlsx` mediante `PhpSpreadsheet` en cinco hojas con fórmulas reales de totales y KPIs vinculados, protegiendo textos con `DataType::TYPE_STRING`. MasterWorkbookReport (`/reportes/libro-maestro`) y MasterWorkbookController (`/reportes/libro-maestro/xlsx`) exponen filtros URL `desde`/`hasta` y descarga `private, no-store, nosniff` sin migraciones ni escrituras.

## CHG-0035 a CHG-0043 — correcciones contables, verificación documental y auditoría CRUD
- **CHG-0035**: desimputación auditada en `CollectionService::deallocate()` (bloqueada ante comisiones o recibos con actividad), reapertura inmutable de recibos confirmados (`recibos_eventos.rce_estado = 'reabierto'`) y extensión de reemplazos.
- **CHG-0036**: limpieza definitiva de 27 archivos de scaffolding Breeze/Volt y paneles obsoletos de `/inicio`.
- **CHG-0037 a CHG-0039**: `DocumentExtractionService` híbrido (`smalot/pdfparser` local + Gemini API opcional con `composer/ca-bundle`), separación archivo vs. ficha en `<x-form-field :state>`, tarjeta `.verification-card`, bloqueo en servidor por conflicto de DNI y `max_execution_time=120`.
- **CHG-0040 y CHG-0041**: wizard de 3 pasos en `InvoiceDirectory` con `maxValidatedStep` validado en servidor, bloqueo ante paciente inexistente o `baja`, obligatoriedad de planilla/informe según reglas y reemplazo restringido exclusivamente tras NC total.
- **CHG-0042 y CHG-0043**: blindaje CRUD Pacientes (DNI 7–9 dígitos, sesiones `>= 1`, cancelación automática de agenda en baja bajo `AgendaLock`) y Obras Sociales (4 canales `portal`/`email`/`whatsapp`/`otro`, requisitos documentales configurables `os_req_*`, CUIT normalizado único, nomenclador `> 0`, y carga rápida inline de autorización en Facturas).
