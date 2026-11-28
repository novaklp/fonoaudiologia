# Contexto actual — 28/11/2026

## Última entrega funcional — CHG-0028
Reporte #2 de cobros, comisiones y recibos habilitado en `/reportes/cobros` (menú lateral e Inicio) con exportación PDF A4 horizontal en `/reportes/cobros/pdf`. Reúne acreditaciones bancarias ordenadas de más reciente a más antigua con sus facturas imputadas, comisiones registradas (distinguiendo vínculo exacto `com_imp_id` de antecedentes por factura) y estado de recibo según snapshot histórico. Filtros por fecha civil de acreditación y obra social persistentes en URL (`desde`, `hasta`, `cobertura`); los totales abarcan todas las coincidencias sin doble conteo de lotes ni de comisiones normales. Sin prorrateo de retenciones, sin cuantificar pasivos desconocidos, sin escrituras ni migraciones. Consulta y PDF disponibles para administración y profesional con autorización de los cuatro dominios en servidor y respuestas privadas `no-store`.

Verificación final: Pint (6 PHP de la entrega), Vite build (61 módulos) y vistas Blade correctos. Suites secuenciales completas: SQLite **228 pruebas / 1.835 aserciones (46,05 s)** y MySQL real `gestion_fono_validation` **228 / 1.835 (50,861 s)**. QA aislado en `8090` con cuentas ficticias (admin y profesional): totales, filtros inválidos sin fallback y con mensajes en español (se agregaron traducciones faltantes en `lang/es/validation.php` y concordancia singular/plural), recarga persistente por URL, enlaces cruzados, PDF A4 horizontal descargado e inspeccionado, y medición sin desbordes en `1440/768/390/320`; consola 0 errores/advertencias. QA detenido; historial Git local sin remoto ni PR. Ver `cambios/CHG-0028.md`.

Pendientes vigentes: libro maestro Excel, reporte/auditoría de comisiones por clínica y balance mensual; procedimiento comprobado de respaldo/restauración; y definiciones de negocio previas para anticipos/ajustes/IOMA-particulares, correcciones/reaperturas contables y reemplazos administrativos sin NC. Las secciones siguientes conservan entregas anteriores.

## Entrega funcional anterior — CHG-0027
Comisiones normales y rendiciones habilitadas en /comisiones, menú e Inicio. Administración selecciona FC cobradas de una clínica, carga neto identificado por FC e importe final manual (también con 0 % histórico), revisa y confirma ítems completos; puede pagar 6 de 8. No se prorratean retenciones. Referencia porcentual exacta sin redondeo desde fac_contexto; no se cambia el catálogo ni FC/cobros. Rendición conserva clínica/actor/token/entrada y detalle con imputación/base/porcentaje/referencia, auditoría atómica, idempotencia y exclusión de duplicados. Comprobantes privados opcionales e historia disponibles; profesional consulta/descarga.

Migración incremental aplicada a principal conservando valores anteriores y conteos, sin fixtures; siete columnas nullable, dos FK restrict, UUID único; esquema/DER regenerados (22 tablas). Neto por FC limitado por bruto y suma de bases por acreditación limitada por su neto, sin distribuir sobrantes. Historia de bases desconocidas o anticipos/ajustes exige revisión; no se inventan compensaciones. Reversión de columnas bloqueada si perdería contexto nuevo.

Verificación final: SQLite 222 pruebas / 1.770 aserciones (44,86 s); MySQL 222 / 1.770 (80,944 s), secuenciales; cuatro escenarios concurrentes MySQL correctos. Build (61 módulos), vistas y Pint correctos. QA ficticio aislado verifica selección de dos de tres FC, 0 % con final manual, revisión/errores/recarga, pendiente restante, adjunto/hash/roles/enlaces y formulario/detalle a 1440/768/390/320 sin desbordes medidos; consola sin errores/advertencias. Corregida y repetida la captura rápida entre selecciones. QA detenido; principal 8088 y MySQL 3308 activos. Historial Git local, sin remoto ni PR. Ver cambios/CHG-0027.md.

Pendientes fuera de esta entrega confirmada: anticipos/ajustes/agregados IOMA-particulares, correcciones/reaperturas contables, recuperación, reportes faltantes y rediseño visual general. Las secciones siguientes conservan estados históricos y pueden mencionar funciones ya completadas.

## Última entrega funcional — CHG-0026
Recibos → Ver detalle → Registrar entrega / confirmación permite registrar hechos externos con fecha/canal/destino/observación y constancia opcional. Usuario confirma preparación y envío directo: sin_solicitud se muestra Pendiente de envío; solicitado queda histórico, sin acción nueva. Enviado sale de pendientes; Confirmado requiere envío real registrado. No se envía email ni se accede a portales. Historial de dominio inmutable en recibos_eventos, actor/UUID, bloqueo/versiones/idempotencia y auditoría atómica; no cambian FC, acreditación, saldos ni plazo histórico.

Validación: SQLite 206 pruebas / 1.618 aserciones (29,58 s) y MySQL 206 / 1.618 (53,612 s), secuenciales. Tres escenarios concurrentes MySQL: reintento idéntico devuelve un evento, tokens distintos/entrada distinta aceptan uno y rechazan otro; un evento y una auditoría por caso. Build/vistas/Pint modificado correctos. QA aislado: envío sin adjunto, errores/recarga, confirmación, filtros URL/bandeja e historia profesional sin escritura. Formulario/detalle en 1440/768/390/320 sin desbordes medidos, capturas inspeccionadas, consola 0 errores/advertencias. Migración aplicada a principal sin fixtures ni cambios de conteos anteriores; esquema/DER regenerados (22 tablas incluida media). Ver cambios/CHG-0026.md.

Pendientes: correcciones/reaperturas de recibos confirmados, comisiones/rendiciones, correcciones contables, recuperación, reportes faltantes y rediseño visual general. Confirmaciones históricas sin fecha de envío requieren revisión, no se inventan fechas. Recibos no requiere pasar por Solicitado. QA 8090 detenido; principal 8088/MySQL 3308 activos e ingreso HTTP 200. Los antecedentes anteriores describen estados de entregas previas.

## Última entrega funcional — CHG-0025
Facturas permite registrar Enviada/Recibida además de auditoría/observación/aprobación; enviar o recibir solo deja FC presentada. Controles sucesivos conservan canal/destino/última situación con fecha nueva e historial; listado muestra última novedad. Ayuda distingue email (autorización/FC/asistencia) y portal (FC/asistencia), con enlace a Documentos. Informe de tratamiento se adjunta privadamente por período. Nuevas clínicas precargan comisión 0 %, editable. No es entrega de recibo de cobro ni módulo de comisiones.

Validación: SQLite 197 pruebas / 1.534 aserciones (24,04 s) y MySQL 197 / 1.534 (43,276 s), secuenciales; build, vistas y Pint de PHP modificado correctos. QA aislado verifica envío/control/recepción, errores/recarga, informe con descarga y hash idéntico, clínica 0 % y profesional sin escritura. Seguimiento/documentos 1440/768/390/320 sin desbordes medidos; capturas inspeccionadas, consola 0 errores/advertencias. Migración aplicada a principal con conteos conservados, sin fixtures. QA 8090 detenido; principal 8088/MySQL 3308 activos, ingreso HTTP 200. Ver cambios/CHG-0025.md.

Aclaración del usuario: lotes no identifican paciente/período, se determina con portal/importe y selección manual; no asignar automáticamente por monto ambiguo. Informe: referencia habitual julio/diciembre, expresada con duda; sin vencimiento automático hasta confirmación. Base neta/final manual de comisión vigente; esta respuesta no define retenciones/neto por FC del lote. Comisiones/rendiciones, entrega de recibos, recuperación y rediseño visual general pendientes. Los resúmenes anteriores son antecedentes y pueden describir funciones ya superadas.

## Entorno de agentes — CHG-0023
VS Code conserva BYOK Gemini y la clave fuera de Git. El diagnóstico confirmó que el fallo anterior no era ausencia de clave: el agente Argon resolvía un modelo ficticio `gemini-4-argon` y recibía 429. Los tres agentes ahora fijan modelos reales; Argon y los agentes liviano/revisor usan `gemini-2.5-flash`, confirmado por una llamada mínima real. Se conservó el nombre Gemini Argon como identidad del agente, nunca como ID de modelo. SecretStorage y la variable local deben conservarse fuera del repositorio. CHG-0022 queda integrado por esta corrección.

## Última entrega — CHG-0021
Inicio incorpora bandeja de recibos pendientes: plazo transcurrido, plazo por revisar y dentro de plazo. Los conteos excluyen enviado/confirmado, sin contar pacientes ni importes. Enlaces a /recibos?plazo=... y filtro de estado mediante ?estado=...; ambos se conservan al recargar. ReceiptQueueService comparte criterio temporal con filtro/etiqueta, instante UTC con precisión de segundos de la persistencia: exactamente en el límite sigue dentro de plazo, posterior transcurrido. No consulta configuración actual para completar plazos desconocidos.

Validación final: 192 pruebas / 1.454 aserciones en SQLite (26,97 s) y MySQL (50,832 s), secuenciales; Pint, build y vistas correctos. QA aislado: 17 tareas,15 pendientes (13 transcurridas,1 por revisar,1 vigente) y2 terminales excluidas; enlaces/filtros/segunda página/recarga/limpieza, errores y detalles comprobados. Profesional consulta sin carga. 21 combinaciones de Inicio/Recibos filtrados/validación en siete anchos320..1920 sin desbordes medidos; detalle320x700 sin corte horizontal y capturas inspeccionadas; consola sin errores/advertencias. Sin CSS nuevo ni cambios de esquema/datos de principal. QA detenido para regresión final,8088 activo.

## Decisiones de comisiones confirmadas por el usuario — 20/11/2026
La base es el neto transferido: FC100.000, transferencia90.000 y retenciones10.000 => base90.000; al25% referencia22.500. El importe final a pagar se ingresa manualmente según lo acordado; no se aplica redondeo automático. Respuestas directas recibidas durante CHG-0021. El módulo aún no está implementado. Falta definir cómo atribuir neto/retenciones de un lote a cada FC y el tratamiento de anticipos/ajustes/saldos; no inventar prorrateos ni calcular importes de paciente con datos globales de transferencia. FC/comisión individual completas, rendición por selección de ítems completos (6de8), sin pagos por mitades, continúa vigente.

## Última entrega — CHG-0020
Cartera pendiente en /cartera: FC exigibles con deuda, filtros por búsqueda/paciente o institucionales/cobertura/período, totales de todas las coincidencias y navegación a FC/Cobros. PDF A4 horizontal agrupado por paciente con subtotales, contactos actuales identificados, alertas cronológicas y página X de Y. Institucionales separadas por sede/cobertura. Contexto de FC histórico; no se toman fondos sin imputar como pago. Consulta y PDF admin/profesional, sin nuevas escrituras, tablas ni migraciones.

Validación final: 187 pruebas / 1.391 aserciones en SQLite (30,34 s) y MySQL (47,827 s), secuenciales; Pint, build y vistas correctos. QA: pago completo desde interfaz retira FC y reduce cartera de 3.711,10 a 3.610,80, persistente tras recarga/reingreso profesional. Filtros/paginación/total de todas las páginas, estados vacíos y enlaces verificados; sin desbordes de página/tarjetas/campos en 320..1920, textos largos y menú contraído. Tablet conserva scroll interno para tabla legible; celular usa tarjetas comunes. PDF de seis páginas renderizado e inspeccionado, 36 FC/4 subtotales, sin texto fuera de márgenes; prueba adicional de importe máximo y nombres/email sin espacios. Paginación común traducida y nota de filtros corregida a 320 px. QA detenido antes de regresión; principal 8088 activo sin fixtures.

Límite: el reporte carga las coincidencias en memoria para una sola lectura coherente de filas/totales; el PDF se genera bajo demanda, no se archiva ni envía. Otros reportes/Excel, comisiones y registro de entrega de recibos siguen pendientes. Recibos externos adjuntos disponibles desde CHG-0019; plantillas esperan formatos del usuario. No hay consulta nueva de negocio para esta entrega.

## Última entrega — CHG-0019
Usuario confirma recibo preparado externamente por ahora; plantillas se diseñarán cuando aporte formatos. Adjuntos privados habilitados en Recibos → Ver detalle → Archivos del recibo. Administrador carga Word DOCX/PDF/JPEG/PNG hasta 10 MiB, profesional consulta/descarga. Se conservan originales, nombre/hash/actor/token y auditoría; no se modifica estado de entrega, plazo, factura, acreditación ni saldos.

ReceiptUploadValidator valida paquete DOCX (sin macros, DTD/entidades ni relación principal externa), límites 10 MiB/50 MiB expandido, sin extracción. Copia temporal privada corta y limpieza garantizada resuelven rutas largas Windows/libzip. DOCX descarga siempre; PDF/imagen permiten consulta/descarga. Filtro temporal privado Livewire admite contenedores DOCX/ZIP; servicios de los demás módulos siguen rechazando Word/ZIP. ReciboCobro utiliza media polimórfica existente, sin migración. Token bloqueado, bloqueo de tarea, transacción y compensación UUID; no reintentos de archivos.

Validación: 181 pruebas / 1.329 aserciones en SQLite y MySQL, secuenciales; build/vistas/Pint correctos. Concurrencia real mismo token: mismo archivo devuelve mismo original a ambos procesos; archivos distintos acepta uno/rechaza otro. Por caso un original y una auditoría. QA real: DOCX inválido rechazado, corrección y carga, descarga por clic con SHA-256 idéntico, persistencia tras reingreso; profesional descarga sin formulario de carga. Detalle y controles en 320/390/768/1024/1440 sin desbordes medidos, capturas inspeccionadas; consola final sin errores/advertencias. Principal sin fixtures, 8088 activo; QA detenido al cierre. Envío/confirmación y plantillas siguen sin implementarse.

## Última entrega — CHG-0018
El usuario aclara que requisito y entrega de recibos dependen de cada obra social: algunas no requieren recibo, otras exigen Word con detalle de lo cobrado por portal o email. Catálogo permite canal portal/email, destino específico e instrucciones. CollectionService conserva esos datos al acreditar; Cobros y Recibos muestran solo esa copia histórica. No se completan condiciones por nombre ni se reescriben cobros anteriores. Destino debe coincidir con canal; canal/destino faltantes permanecen por definir.

La consulta vigente es quién prepara el Word: externo adjunto o generado por el sistema. No se presume generación ni se habilita emisión/adjunto/entrega automática. Requisito false sigue evitando tareas. Catálogo administrativo; consulta de las condiciones por ambos roles.

Validación: 173 pruebas / 1.274 aserciones en SQLite y MySQL secuenciales, build/vistas y Pint. QA real: destino incompatible rechazado, configuración email guardada y recuperada tras recarga; tarea/cobro anteriores conservan portal original, consulta profesional sin escritura. Formularios y detalles en 320/390/768/1440 sin desbordes medidos y capturas inspeccionadas, consola sin errores/advertencias. Tres columnas nullable migradas, diccionario/DER regenerados sin nuevas cardinalidades. Principal sin fixtures; QA detenido al cierre, 8088 activo.

## Última entrega — CHG-0017
Cola de Recibos en /recibos. Cada nueva imputación completa cuya acreditación conserva requiere_recibo=true crea una tarea sin_solicitud dentro de la transacción y auditoría del cobro. No finge solicitud/envío. Una por factura/acreditación; cobros_mutex, locks y clave única evitan duplicados. Plazo desde la hora real de acreditación en horas corridas, usando solo snapshot; datos insuficientes quedan con plazo nulo por revisar. No backfill automático de pagos anteriores.

Administrador/profesional consultan filtros, detalle, historia y enlaces a FC/acreditación. Cobros incorpora ?acreditacion=ID y acceso a tareas filtradas. Emisión/adjunto/entrega no implementados aún: sigue pendiente la consulta sobre origen externo o generación interna del recibo. Comisiones siguen pendientes de bases/redondeos/anticipos.

Validación: 168 pruebas / 1.239 aserciones en SQLite y MySQL secuenciales; 11 específicas / 56 aserciones repetidas al cierre. Concurrencia real: mismo banco / misma FC, una aceptada y otra rechazada, una imputación, una tarea y cuatro auditorías por caso. Build/vistas y Pint correctos. QA: pago de FC100,30 desde UI crea tarea, plazo/historia y enlaces persisten tras recarga y reingreso profesional. 21 combinaciones de listados (Recibos/Cobros/Inicio) en 320..1920 y cuatro tamaños del detalle sin desbordes medidos; capturas inspeccionadas, consola sin errores/advertencias. Reversión/reaplicación de índices MySQL conserva tareas/auditoría/FK. Principal sin datos ficticios; 8088 activo y QA detenido al cierre.

## Última entrega — CHG-0016
Alertas de cobro disponibles en /alertas, Inicio y etiquetas de Facturas. Detecta una FC pendiente cuando el mismo paciente tiene un período posterior cobrado con imputación completa; compara períodos de prestación, admite cambios históricos de cobertura/sede y excluye NC/anuladas/reemplazadas/institucionales/períodos inválidos. Consulta derivada, sin crear notificaciones persistidas ni cambiar historia. Cobro completo o NC total retira el aviso al actualizar. Consulta admin/profesional.

Verificación: 157 pruebas / 1.183 aserciones por motor SQLite y MySQL, secuenciales. Build/vistas correctos. QA real: filtros, enlaces a ambas FC, recarga, pago íntegro 100,30 y resolución persistente; profesional sin escritura. Matriz de 21 combinaciones (Alertas, Facturas, Inicio; 320..1920) sin desbordes medidos; consola sin errores/advertencias. QA detenido al cierre; 8088 activo. Sin datos ficticios en principal ni cambios de esquema.

Pendientes de negocio ya consultados: origen del recibo (externo adjunto o generado aquí), bases/redondeos/anticipos de comisiones. No habilitar esos circuitos por suposición. Las alertas de vencimientos/lectura/archivo no se declaran implementadas.

## Entorno
Raíz C:\xampp\htdocs\fonoaudiologia. Laravel 12, Livewire 3, Tabler 1.7.5, PHP 8.3 y MySQL 8.4 portables. Servidor local 8088, MySQL 3308. No usar el PHP 8.0 ni MariaDB 3306 de XAMPP para ejecutar esta aplicación.

## Regla vigente de cobros y comisiones — CHG-0015
El usuario aclaró el 20/11/2026: ninguna factura admite pagos parciales; ninguna comisión individual a una clínica se paga por mitades. Una rendición podrá seleccionar 6 de 8 comisiones completas y dejar 2 pendientes. Esta aclaración sustituye expresamente la respuesta previa sobre parciales conservada en CHG-0012. El cálculo/pago de comisiones sigue pendiente de bases y redondeos; no está habilitado.

Cobros selecciona FC completas y calcula importes en servidor, sin campo editable de importe por FC. Misma cobertura, sin pagos anteriores y saldo bancario suficiente. Se permiten fondos bancarios sin asignar, conservados y visibles. Neto + retenciones documentadas cancelan el bruto. No modificar historia: posibles parciales antiguos quedan consultables, bloqueados para nuevas asignaciones y sus reintentos idénticos no duplican registros. Auditoría principal previa: cero facturas con pagos.

## Entregas verificadas
Fase 1: acceso, roles, configuración, clínicas, obras sociales, resoluciones, usuarios, auditoría y esquema. CHG-0001: reglas permanentes y memoria estructural. CHG-0002: gestión de pacientes, búsqueda/filtros, alta/edición, baja/rehabilitación, permisos y bloqueo de ediciones desactualizadas.

CHG-0003: DNI único por paciente en servicio y base; muchas autorizaciones por paciente, cada una con cobertura y vigencia propias. Carga manual pendiente o validada por una persona, renovación como nuevo registro vinculado, filtros por período, correcciones con motivo y auditoría visible en ficha/autorización. Captura histórica de paciente/cobertura al validar; auditoría conserva contexto de cobertura incluso en borradores. Cambiar cobertura actual nunca modifica autorizaciones anteriores.

Acceso: Pacientes → Autorizaciones. Administrador crea, edita y renueva; profesional consulta. Sin eliminación física. No hay duración anual obligatoria, restricciones de solapamiento ni conversión de sesiones semanales a mensuales inventadas.

## Agenda — CHG-0004 y CHG-0005
Horarios semanales recurrentes implementados en Pacientes → Horarios y /agenda. Una franja por día/sesión, duración explícita 30/45/60 minutos, fin calculado por servidor, sede y vigencia. Agenda única de una profesional con control global entre sedes, confirmado expresamente por el usuario en CHG-0005. La consulta queda resuelta. Una futura variante para varios profesionales reutilizará las reglas comunes, pero requiere asignación y disponibilidad por profesional; no está implementada.

Se rechazan superposiciones con pacientes distintos o el mismo paciente y se admiten turnos contiguos. Solo hay conflicto cuando las vigencias comparten una ocurrencia real del día seleccionado. Autorización opcional del mismo paciente: debe estar validada y cubrir toda la franja; máximo de sesiones semanales cuando esa unidad esté confirmada, sin convertir meses a semanas. Los cambios de autorización incompatibles con horarios se rechazan. Edición/cancelación requieren motivo y conservan auditoría; formularios desactualizados no sobrescriben. Cancelar libera toda la reserva; para finalizar desde una fecha se acorta la vigencia.

AgendaLock serializa escrituras y cambios de autorización mediante la fila interna configuraciones.agenda_mutex. No editar/eliminar esa fila ni exponerla como preferencia. Administrador gestiona; profesional consulta. La agenda no confirma asistencia, no omite feriados ni genera facturas.

## Validación más reciente
CHG-0015: 150 pruebas / 1.132 aserciones en SQLite y MySQL secuenciales; concurrencia real con facturas completas, build/vistas y QA. Auditoría UX/UI: 77 combinaciones de 11 módulos en anchos 320..1920, menú contraído x=80 y pruebas de texto largo. Selección de FC sin importe editable; saldo insuficiente rechazado, ambas FC QA cobradas completas y recuperadas tras recarga; profesional consulta sin controles de escritura. Layout común Grid, gutter estable y filtros alineados. QA detenido tras verificación y última regresión; 8088 activo. Ver cambios/CHG-0015.md.

Validación anterior:
CHG-0014: detalle de Cobros muestra el plazo histórico de recibo desde acreditación en horas corridas. Servicio de lectura: usa solo snapshot, UTC/local, sin inventar horas antiguas ni actualizar por cambios de catálogo. 147 pruebas / 1.116 aserciones por motor SQLite/MySQL, build/vistas y QA 1440/768/360 con fechas vigente/transcurrida y recarga. QA 8090 activo tras suites; detener antes de MySQL. No activa todavía generación/adjuntos/entrega de recibos. Ver cambios/CHG-0014.md.

Validación visual anterior:
CHG-0013: Tabler local; 139 pruebas / 1.079 aserciones en SQLite y en MySQL, secuenciales. Build/vistas y npm audit correctos. Trece rutas revisadas en tres tamaños, matriz adicional de reflow 320..1440, formularios con pie visible a 320×568 y 640×480, guardado/persistencia y roles QA. Sin desbordes en las mediciones ni errores JS en el recorrido final. BD principal sin operaciones ficticias, 8088 activo; QA detenido después de MySQL. Ver cambios/CHG-0013.md.

Validación funcional anterior:
CHG-0012: 139 pruebas / 1.079 aserciones en SQLite y las mismas 139 / 1.079 en MySQL, secuenciales con QA detenido. Concurrencia adicional con dos procesos por caso: mismo banco / misma factura, una operación aceptada y otra rechazada, una imputación y tres auditorías consistentes por caso. Build y view:cache correctos. QA 8090 con datos ficticios: registro/error/corrección, dos transferencias distribuidas entre dos FC en parciales hasta saldo cero, originales privados 200/no-store, navegación cruzada, persistencia tras reingreso y consulta profesional. Capturas escritorio 1440, móvil 390/360 y modal 321/321 sin desbordes. Ver cambios/CHG-0012.md. Datos principales intactos; servidor principal 8088 activo.

## Última entrega documental — CHG-0007
El usuario aprobó conservar los nombres oficiales exclusivamente en la tabla técnica media de MediaLibrary. La excepción está registrada en AGENTS. CHG-0006 queda integrado y su consulta cerrada.

Pacientes → Documentos permite carga privada de PDF/JPEG/PNG hasta 10 MiB, filtros por tipo/período/autorización, consulta, visor y descarga original. Una autorización conserva sus originales sin período mensual obligatorio y los comparte al consultar los meses que cubre. Archivos de la autorización es accesible desde su detalle. Otros documentos requieren YYYY-MM y admiten autorización opcional del mismo paciente.

DocumentoPeriodo utiliza MediaLibrary, ruta/nombre generados en servidor, SHA-256 y contexto histórico. No sobrescribe ni borra originales. Cada carga crea otro registro; un token bloqueado evita duplicar una solicitud repetida. Documento/media/auditoría se guardan en transacción y se compensa el directorio UUID de esa carga ante fallos. No reintentar automáticamente transacciones que hayan escrito archivos.

Administrador carga; profesional consulta/descarga. Endpoints autenticados comprueban paciente, permiso e integridad, con no-store/private. No se generan enlaces públicos temporales. Discos documents y document_uploads privados; QA usa raíces distintas bajo .runtime. El service worker sigue sin cachear datos. El visor PDF usa las capacidades del navegador y ofrece abrir/descargar como alternativa.

Adjuntar no valida autorizaciones/firmas/sesiones ni crea una factura contable. OCR, reemplazos/destrucción y proveedores externos siguen pendientes. 20 tablas del dominio más media técnica: 21 documentadas desde MySQL.

## Comprobantes — CHG-0008
Facturas (/facturas) está disponible desde menú, navegación móvil y pacientes. Registra FC externas ambulatorias/institucionales, identidad tipo/punto/número canónica, fechas/CAE, período, descripción, sesiones, importes y porcentajes. ExactDecimal y BigDecimal preservan decimales sin float, conversión de semanas ni redondeos supuestos. El usuario confirmó guardar los datos reales y advertir diferencias. No se emite ni verifica contra servicios de ARCA.

Cada FC conserva contexto de paciente/DNI/afiliado, sede/porcentaje, obra social/CUIT, autorización/resolución, configuración fiscal y advertencias al cargar. Datos faltantes se advierten sin inventar. Identidad e importes no se editan ni eliminan por interfaz. Token bloqueado y clave única evitan duplicados. Administración registra; profesional consulta.

El usuario confirmó NC total solamente: registrar desde FC conserva la factura, crea NC por el total y cambia la FC a anulada_nc, en una transacción con auditoría y bloqueo. fac_nc_de_id único enlaza la NC. Scope exigibles excluye NC/anuladas/reemplazadas. Movimientos bancarios/comisiones previos requieren un circuito de revisión posterior; no se revierten solos. NC parcial no implementada. Los reemplazos vinculados se incorporan en CHG-0009 para el caso respaldado por NC total.

Presentaciones/respuestas se agregan como novedades conservadas con fecha local guardada UTC, canal/destino/estado/observación. Última novedad actualiza presentada/observada/aprobada; no implica cobro ni envía emails. Huella normalizada de atributos y último evento impide sobrescrituras desactualizadas aun sin cambio de estado.

Originales propios de Factura usan MediaLibrary privado: múltiples archivos conservados, PDF/JPEG/PNG hasta 10 MiB, UUID/hash/autor/token y auditoría; compensación por directorio ante fallo sin reintento SQL de archivos. Endpoint valida permiso, pertenencia e integridad y responde private/no-store. Soporta institucionales sin paciente ficticio. También se puede vincular un documento mensual tipo factura del mismo paciente/período. Adjuntar después no cambia las advertencias históricas de la carga inicial.

## Última entrega — CHG-0009
En el detalle de una FC anulada por NC total, Vincular factura de reemplazo permite seleccionar otra FC ya registrada, comparar datos conservados e importes, indicar motivo y confirmar. Se mantiene la NC y el origen pasa a reemplazada con fac_reemplazada_por_id, motivo, fecha y actor. Ambas facturas conservan sus originales, contexto e importes reales; la nueva no se reescribe ni se modifican sus presentaciones. La anterior continúa fuera de exigibles. Se puede navegar en ambos sentidos y a la NC.

InvoiceReplacementService valida tipo FC/distintos, NC total vinculada al origen, motivo y aceptación, versiones de ambos comprobantes y ausencia de ciclos. Una repetición idéntica no duplica eventos; no se sobreescriben vínculos existentes ni se transfieren movimientos contables. La fila interna facturas_reemplazo_mutex serializa todo el grafo; no es una configuración de usuario. Bloqueo ordenado de filas y auditoría del origen/destino en una transacción. El esquema existente admite varios antecedentes por destino; no se inventó una unicidad inversa.

Los reemplazos administrativos sin NC fueron consultados y siguen sin habilitar a falta de esa decisión. Esta entrega completa el caso independiente con NC total ya registrada. No se afirma que ARCA haya confirmado el vínculo ni se emiten comprobantes. Administración vincula; profesional consulta.

## Interfaz actual — CHG-0013
Tabler 1.7.5 real, local y fijado en npm; reemplaza Tailwind y estilos acumulados de CHG-0010. Componentes de Bootstrap/Tabler en todas las vistas activas; paginación Bootstrap Five, controles, tarjetas, tablas, botones y avisos compartidos. Sidebar desde 992 px; tablas con scroll interno accesible o tarjetas bajo 768 px. Formulario de FC agrupado y cuerpo desplazable con encabezado/acciones visibles. Sin cambios de esquema, servicios o reglas; bindings Livewire conservados. Ver DISENO_INTERFAZ.md y cambios/CHG-0013.md.

## Próximo trabajo
Recibos de cobro, seguimiento de entrega y alertas cronológicas. Registro e imputación de cobros por lotes ya disponibles en CHG-0012. Reemplazos con NC total ya están disponibles. Registro de FC/NC totales, presentaciones y originales privados ya implementado. Facturas completas con cancelación por neto más retenciones documentadas; pagos parciales de FC expresamente descartados en CHG-0015. Antes de comisiones acordar bases y redondeos. OCR con validación humana queda para una entrega posterior; consultar proveedor/costos/alcance antes de integrarlo. Registrar impacto previo y revisar especificación antes de implementar. No presentar paquetes instalados o esquema reservado como funciones terminadas.

## Decisiones firmes
- Este sistema particular es para una sola profesional. Agenda única entre sedes; varios usuarios de acceso no implican varias agendas. Una versión futura para varios profesionales es una extensión prevista, no activa.
- Un DNI identifica una sola ficha; el usuario confirmó que puede tener múltiples autorizaciones y cambios de obra social con histórico.
- Comprobantes emitidos externamente en ARCA y cargados al sistema.
- Planillas firmadas fuera del sistema y adjuntadas; no interpretar firmas ni tokens.
- Autorizaciones requieren validación humana. Adjuntos privados implementados; extracción automática pendiente.
- Las facturas registradas conservan sede/cobertura/importes y contexto fiscal históricos propios.
- No inventar reglas faltantes: consultar y continuar lo independiente.
- Mantener unidad UX/UI y auditar backend y frontend en cada entrega.
- Facturas y cada comisión individual completas. Una rendición de clínica puede abarcar un subconjunto de comisiones completas (6 de 8), sin fraccionar cada una.

## Pendientes de negocio
Recibos: la consulta de pagos parciales quedó resuelta al descartarlos para facturas. Sigue pendiente definir documento emitido externamente/adjuntado versus generado aquí. CHG-0014 calcula el plazo histórico confirmado; no activar emisión/entrega por defecto.

Base de comisión, anticipos y redondeos siguen pendientes. Las retenciones documentadas siguen confirmadas; CHG-0015 descarta pagos parciales de FC. El DNI ya está resuelto. La decisión estructural de CHG-0006 está aprobada y aplicada en CHG-0007. Las decisiones de importes reales y NC total de CHG-0008 también están confirmadas. La consulta de CHG-0009 sobre reemplazos administrativos sin NC permanece pendiente; no se habilitó ese caso.

## Historial y cuidados
Git local conserva la base y entregas CHG. No existe remoto ni PR creado. HISTORIAL_CAMBIOS.md registra referencias reales. Diccionario y DER se regeneraron desde MySQL después de las migraciones incrementales; 20 entidades del dominio y la tabla técnica media.
No tocar datos principales al probar. Base destructiva exclusiva: gestion_fono_validation, con cookie/sesiones/caché separados. El QA de esta entrega se detuvo al finalizar; el servidor principal sigue activo. No borrar sesiones de uso diario ni credenciales. Espacio de disco limitado: evitar descargas grandes y archivos innecesarios.

## Recuperación de acceso — CHG-0011
El titular autorizó restablecer el acceso del administrador local y comunicar la nueva contraseña en el chat para pruebas. Operación con hash, token rotado y auditoría atómica; script temporal retirado. Ingreso y recarga verificados en 8088/inicio en navegador de pruebas visible. No almacenar la contraseña en documentación/Git ni habilitar acceso sin autenticación. Sin cambios de código o esquema.

## Cobros: decisiones confirmadas e implementadas
La aclaración vigente CHG-0015 descarta pagos parciales de facturas. El importe completo que cancela la factura es neto transferido más retenciones documentadas. Plazos de recibo desde fecha/hora de acreditación en horas corridas. No extender esto a comisiones, redondeos o anticipos sin acuerdo. Registro e imputación de cobros implementados en CHG-0012. Recibos/alertas conservan alcance posterior explícito hasta completar sus circuitos.


## Registro e imputación de cobros — CHG-0012
/cobros registra acreditaciones reales con obra social, banco, OP/lote, fecha/hora local, bruto/retenciones/neto y contexto histórico de cobertura/plazo. Bruto = neto + retenciones exactos; no aplica porcentajes estimados. Permite dejar fondos sin asignar. Selección manual 1:N de FC completas de la misma cobertura, sin pagos anteriores y con saldo bancario suficiente; importes obtenidos por servidor. Se aplica el bruto documentado; no se prorratean retenciones por factura. Cada imputación aceptada cancela por completo la FC, que pasa a cobrada y deja de ser exigible. Facturas muestra importes cobrados/saldo y enlaces a acreditaciones; Cobros enlaza cada FC.

CollectionService bloquea cobros_mutex, cabecera y FC ordenadas, con auditoría atómica de imputaciones/facturas/cabecera. UUID/actor/entrada normalizada evitan duplicar reintentos; se compara JSON sin depender del orden de claves de MySQL. Cobros y distribuciones no se editan/borran por interfaz; ajustes, devoluciones y desimputaciones requieren diseño posterior. NC/reemplazos siguen rechazando FC con movimientos. Se oculta la acción de NC inválida en la vista cuando existen pagos u otros movimientos bloqueantes.

Respaldos PDF/JPEG/PNG de hasta 10 MiB en MediaLibrary privado, conservados con UUID/hash/autor/token; controlador autenticado valida pertenencia e integridad y responde no-store/private. Se compensan archivos ante fallo sin reintentar transacciones de copia. Administración registra/imputa/adjunta; profesional consulta/descarga. No crea automáticamente recibos, alertas, liquidaciones ni transferencias bancarias. El plazo futuro de recibos se confirmó en horas corridas desde acreditación; los parciales de FC fueron descartados; resta definir si el recibo se emite externamente o en este sistema.


## Diagnóstico general — CHG-0024 — 21/11/2026
Revisión documental y técnica sin cambios funcionales. Ejecución final secuencial SQLite: 192 pruebas / 1.454 aserciones (17,57 s); build y auditorías Composer/npm aprobados, sin avisos reportados. Pint global detecta formato en 11 archivos. Web 8088 y MySQL 3308 no respondieron, también fuera del aislamiento; MySQL y QA visual no revalidados. Prioridades: respaldo/restauración comprobada, cierre de entrega de recibos, atribución neta por FC antes de comisiones y consolidación de resúmenes documentales contradictorios. Consultas presentadas sin respuesta registrada. Ver cambios/CHG-0024.md para evidencia, límites e incidencia de suites superpuestas resuelta mediante repetición secuencial. No implica nueva entrega funcional ni reemplaza decisiones confirmadas.
