# Decisiones de implementación — 19/11/2026

- El usuario autorizó migrar a Laravel con soporte. Se usa Laravel 12 por compatibilidad de los paquetes solicitados, con soporte de seguridad hasta febrero de 2027. Planificar actualización antes del fin del soporte. Laravel 13 no resolvió las dependencias originales de Tinker. No se desactivó el bloqueo de avisos de seguridad de Composer.
- PHP 8.3 y MySQL 8.4 LTS son portables y exclusivos del proyecto. XAMPP permanece sin modificaciones.
- Facturación inicial: registro de comprobantes ya emitidos en ARCA, confirmado por el usuario.
- Se preserva la especificación original en docs/ESPECIFICACION_ORIGINAL.txt.
- El ZIP anterior no está disponible localmente: se construye una nueva base bajo la instrucción de avanzar del usuario.
- No hay usuarios ni contraseñas predeterminadas: el primer administrador se crea desde una pantalla accesible solo por loopback.
- No se inventan CUIT, correos, portales ni aranceles. Clínicas y porcentajes se inicializan con lo expresamente indicado.
- La clave del comprobante es compuesta por tipo, punto de venta y número; fac_numero por sí solo no identifica de manera única comprobantes de distinto tipo o punto de venta.
- Se añaden autorizaciones y documentos_periodo para el historial solicitado. Se reserva el esquema; la extracción documental no está implementada.
- Las tablas de IA reservan estructura mínima, sin proveedor ni credenciales.
- Respaldo destino es configuración: no representa una integración implementada con S3 o Drive.
- Los módulos posteriores figuran pendientes hasta completar y probar sus reglas; no muestran datos ficticios.


- CHG-0002: timestamps de Laravel almacenados en UTC; fechas/horas de presentación y calendario de bajas se muestran/validan con America/Argentina/Buenos_Aires. No se reinterpretan timestamps históricos.
- CHG-0002: permisos iniciales de pacientes conservadores: administrador crea/edita; profesional consulta. No se conceden permisos de escritura por mera presencia de botones.

- CHG-0003: el usuario confirmó una ficha por DNI, muchas autorizaciones por paciente y renovación con historial; los cambios de obra social no alteran autorizaciones anteriores.

- CHG-0003: la renovación propone la cobertura/afiliado actuales en un formulario sin confirmar; exige nuevas fechas explícitas. No impone años completos ni convierte frecuencias. Los adjuntos/OCR se implementan después de la carga manual; auditoría conserva nombres/CUIT de cobertura, incluso para pendientes, y la confirmación captura el contexto completo del paciente.

- CHG-0004: horarios por día de semana con vigencias explícitas, duración de 30/45/60 minutos y límite final calculado en servidor. Intervalos [inicio, fin) permiten turnos contiguos. Control de sesiones semanal solo para autorizaciones confirmadas con unidad semana, sin convertir cantidades mensuales. Agenda única entre sedes, posteriormente confirmada para una sola profesional por el usuario en CHG-0005.
- CHG-0004: una fila interna agenda_mutex en configuraciones serializa reservas y ediciones de autorizaciones, evitando dobles reservas incluso sobre una agenda vacía. No es configuración de negocio ni se muestra en Settings. Cambios incompatibles de autorización se rechazan hasta ajustar/cancelar horarios. La agenda no implica asistencia, feriados, facturación ni renovación automática de horarios.

- CHG-0005: alcance confirmado para una profesional. Conservar el motor de horarios reutilizable; una variante futura para varios profesionales necesita asignación/disponibilidad por profesional y control simultáneo del paciente entre agendas. Los roles de usuarios actuales no crean profesionales de atención. No se activa un modo de varias agendas ni se declara implementado.

## Consulta estructural de CHG-0006 — resuelta en CHG-0007
Se propone usar el esquema oficial de infraestructura de MediaLibrary en su tabla media, manteniendo prefijos en el dominio. El paquete consulta nombres literales de columnas; un modelo personalizado por sí solo no resuelve todos los renombrados. El usuario aprobó la excepción limitada a infraestructura y autorizó continuar. Se aplicó en CHG-0007 y se agregó su alcance exacto a AGENTS. Detalle y tabla concreta en propuestas/ADJUNTOS_PRIVADOS.md.

- CHG-0007: originales de autorización sin período mensual duplicado, vinculados a su autorización; los demás documentos tienen período YYYY-MM. No se interpreta el adjunto como validación clínica ni factura contable. Archivos y temporales privados, UUID por carga, conservación del original y hash; compensación de archivos ante rollback SQL. No reintentar automáticamente transacciones con archivos.

- CHG-0008: el usuario confirmó registrar importes/sesiones del comprobante real y advertir diferencias frente a autorización/arancel. No recalcular ni redondear importes. Decimales con punto o coma, sin separadores de miles. Las comparaciones exactas pueden advertir diferencias sin prescribir un redondeo contable.
- CHG-0008: el usuario confirmó NC total únicamente. fac_nc_de_id único conserva el vínculo y la FC queda anulada_nc. NC y FC anuladas se excluyen de exigibles. NC no implica devolución bancaria. No se habilita reversión de movimientos contables previos ni NC parcial.
- CHG-0008: las presentaciones son eventos nuevos (portal/email), sin reescribir respuestas anteriores. Aprobación no equivale a cobro. Administración registra; profesional consulta. No edición destructiva de identidad o importes de comprobantes emitidos.
- CHG-0008: originales de comprobantes pueden pertenecer directamente a Factura, incluida institucional, sobre la misma infraestructura privada aprobada. No crear pacientes ficticios para respaldar comprobantes globales.

- CHG-0009: se completa el vínculo entre comprobantes existentes para el caso respaldado por NC total. No se habilita la extensión administrativa sin NC mientras la consulta al usuario siga pendiente. Se conservan NC, importes, contexto y originales; no hay corrección destructiva ni transferencia de cobros/comisiones.
- CHG-0009: mutex interno facturas_reemplazo_mutex serializa el grafo completo, además del bloqueo ordenado por ID y la huella de ambos comprobantes. Evita ciclos de longitud arbitraria incluso en operaciones sobre pares disjuntos. La repetición idéntica conserva el vínculo sin duplicar auditoría; no existe desvinculación ni cambio de destino por interfaz.
- CHG-0009: se respeta la cardinalidad de la FK existente (varios antecedentes pueden apuntar al mismo destino), sin añadir restricciones de unicidad no acordadas. Las diferencias de importes/período/cobertura se muestran para revisión explícita con motivo, sin alterar datos reales.
- CHG-0009: los fixtures de fecha de baja de PatientTest ahora usan consultorio.timezone. El rechazo del backend era correcto al cruzar medianoche UTC; no se modificó esa regla ni la zona horaria de almacenamiento.

- CHG-0010: se conserva Tailwind 3/Livewire y se normaliza la interfaz compartida. Flux actual exige actualizar Tailwind y Tabler incorpora Bootstrap; no se mezclan motores visuales para esta entrega. Lucide se integra como SVG locales revisados y con licencia, sin JavaScript adicional ni CDN. La solicitud visual no habilita nuevos módulos o reglas contables. Ver DISENO_INTERFAZ.md.


- CHG-0012: el usuario confirma pagos parciales acumulables y cancelación por neto transferido más retenciones documentadas. El bruto del lote se distribuye manualmente; retenciones totales se conservan sin prorratear ni calcular tasas. Fondos no distribuidos quedan identificados; no se imputa por defecto ni se absorben diferencias.
- CHG-0012: cada asignación es transaccional y auditada; un mutex interno más bloqueo ordenado de FC protege saldos ante procesos concurrentes. No se incorporan modificaciones destructivas, desimputaciones, devoluciones o comisiones sin acordar sus reglas. Plazos de recibos confirmados en horas corridas desde acreditación, circuito aún pendiente.
- CHG-0012: la acreditación conserva contexto/actor/token y fecha/hora UTC junto con fecha local. Datos anteriores mantienen metadatos nulos. Originales bancarios usan MediaLibrary privado ya aprobado; no se extiende la excepción de nombres de columnas técnicas a entidades de dominio.

- CHG-0013: el usuario solicita expresamente un framework ante fallas visuales persistentes. Se sustituye la decisión visual de CHG-0010: Tabler 1.7.5 local y fijado en lockfile, con sus componentes reales y paginación Bootstrap Five. Se retira Tailwind para evitar resets en competencia. Sin CDN ni JS duplicado de Bootstrap; interacción con Alpine/Livewire existentes. No modifica reglas de negocio.

- CHG-0014: horas corridas desde acreditación, incluyendo fines de semana, calculadas en UTC con copia inmutable. Interpretar solo el requisito/plazo conservados en el cobro; no reconsultar configuración actual ni imputar medianoche a registros antiguos. Plazo transcurrido no significa recibo sin entregar. Decisiones de parciales y origen del recibo consultadas, todavía sin respuesta.

- CHG-0015: aclaración directa del usuario sustituye parciales de CHG-0012: facturas y comisiones individuales completas. Solo una rendición de clínica puede seleccionar parte del conjunto de comisiones (6 de 8), siempre por ítems completos. Comisiones no se implementan sin bases/redondeos acordados. Nuevas imputaciones por total de FC calculado en servidor, validación de todo el lote, sin modificar historia. Ningún pago parcial en principal al auditar; compatibilidad de lectura/reintento de históricos conservada.
- CHG-0015: Grid común sustituye compensación fixed+margin-left. Tabler sigue siendo el único framework; no se instala otro paquete para ocultar la causa. Sin overflow:hidden global. Scrollbar-gutter estable y verificaciones por límites de tarjeta/campo además del documento.

- CHG-0016: implementación de la regla explícita original `SALTO — Mes post. cobrado`. Comparación por paciente y período YYYY-MM válido, incluso tras cambio de cobertura/sede; estado cobrada exige respaldo completo en imputaciones. Referencia posterior más reciente, desempate por ID. Sin alerta para institucionales, NC, anuladas, reemplazadas, períodos inválidos ni transferencias sin imputar.
- CHG-0016: alertas activas calculadas al consultar, sin escribir notificaciones ni inventar reglas de leído/archivo/entrega. Una fila por FC pendiente; cobrarla o anularla resuelve la alerta. No se altera la prohibición de pagos parciales.

- CHG-0017: se implementa la parte independiente de la decisión de origen del recibo: crear y consultar la tarea pendiente al imputar cada FC completa. El usuario sigue consultado sobre emisión externa o generación interna. No inferir respuesta ni habilitar entrega.
- CHG-0017: no hay backfill implícito de cobros antiguos ni creación al consultar. Solo requisito true guardado en cob_contexto crea tarea; false/desconocido no se sustituyen por el catálogo actual. Requisito true sin plazo/hora crea tarea por revisar, sin fecha inventada. Índice único y bloqueo compartido protegen concurrencia. Auditoría en la misma transacción del cobro.

- CHG-0018: aclaración del usuario confirma entrega dependiente de la cobertura: portal con Word detallando lo cobrado o email; algunas coberturas no requieren recibo. Se parametrizan canal/destino/instrucciones y se conserva snapshot, sin asignar valores por nombre de cobertura ni reescribir antecedentes.
- CHG-0018: la preparación del Word (externa o generada aquí) continúa consultada; no presumir respuesta ni activar adjuntos/emisión/envío. El destino específico puede quedar por definir. Un destino informado exige canal y debe ser URL http/https para portal o correo válido para email.

- CHG-0019: el usuario confirma que genera el recibo externamente por ahora. Se adjunta el original a la tarea; plantillas quedan para cuando provea formatos. No se marca envío por adjuntar y no se envían comunicaciones.
- CHG-0019: Word admitido como DOCX, además de PDF/JPEG/PNG. Validador separado y descarga obligatoria para DOCX; los otros módulos no amplían sus formatos finales. Filtro temporal privado admite ZIP solo para transportar DOCX y validación de paquete limita expansión, macros y XML. Copia temporal corta evita fallo de libzip con rutas largas de Windows y se elimina siempre.

- CHG-0020: implementar el reporte #4 explícito original (cartera PDF por paciente) y su consulta, sin inferir reglas de comisiones/vencimientos. FC exigible con saldo positivo según ledger; estados cobrados/anulados/reemplazados/NC no son deuda. Históricos parciales solo lectura; prohibición vigente de nuevas asignaciones parciales intacta.
- CHG-0020: el conjunto filtrado completo se obtiene una vez y se pagina en memoria para compartir datos con totales/PDF. BigInteger permite sumar por encima del límite de importe individual sin float. Volúmenes masivos requerirán exportación por lotes y evaluación de memoria, no implementada para el alcance de una profesional.
- CHG-0020: los contactos no estaban en fac_contexto; se usan datos actuales de ObraSocial y se rotulan como actuales, nunca se presentan como históricos. PDF no crea comprobantes ni demuestra envío; no hay integración remota. Tabler y componentes comunes continúan como único sistema visual.

- CHG-0021: prioridad derivada de las tareas históricas existentes, sin nuevas notificaciones persistidas ni envío. Plazo transcurrido no demuestra incumplimiento ni confirma ausencia de entrega externa. Sin umbral próximo a vencer inventado. enviado/confirmado excluidos del resumen de pendientes.
- CHG-0021: comparación UTC normalizada a segundos para coincidir con persistencia/SQL; se captura un instante por render. En el límite exacto conserva dentro de plazo. NULL se identifica por revisar. Validación explícita de filtros evita convertir una URL inválida en consulta de todo el universo.
- Confirmación directa del usuario durante CHG-0021: comisión basada en neto transferido (ejemplo90.000x25%=22.500), importe final manual según acuerdo. No redondeo ni prorrateo automático. Esta respuesta resuelve base/importe manual pendientes anteriores; no define neto por FC dentro de lotes ni anticipos/ajustes. Módulo pendiente.


- CHG-0025: separar presentación de factura de recibo posterior al cobro. Registrar envío no presume recepción/auditoría/aprobación; controles manuales conservan historia. Email lleva autorización/FC/asistencia; portal FC/asistencia. Guía operativa, sin certificar adjuntos enviados ni automatizar comunicaciones. Informes privados habilitados; julio/diciembre es referencia del usuario expresada con duda, sin calendario automático. Lotes se identifican manualmente con portal/importe; coincidencia de monto no autoriza atribución automática ni prorrateo de retenciones. Comisión configurable en Clínica ya existía; se precarga 0.00 en alta sin cambiar reglas o históricos.


- CHG-0026: usuario confirma constancia opcional y preparación/envío directo de recibo. Sin solicitud intermedia obligatoria: etiqueta pendiente de envío conserva código sin_solicitud y solicitado es histórico. Fecha/canal/destino/observación describen el hecho real externo; enviar y confirmar son registros humanos, sin comunicaciones automáticas. Confirmación requiere envío conocido; no reabrir confirmado ni fabricar fechas antiguas. Historial separado en recibos_eventos, UUID/actor, triggers inmutables, control de versión y auditoría transaccional. Sin cambios de bases de comisión.


- CHG-0027: usuario confirma neto manual por FC sin repartir retenciones, primera entrega normal y final manual incluso con 0 % histórico. Se habilita selección de ítems completos (6 de 8), sin anticipos/ajustes/agregados IOMA-particulares. Referencia exacta sin redondeo; importe acordado positivo manual se registra completo. No usar porcentaje actual cuando falta contexto histórico.
- CHG-0027: controlar base por FC contra bruto y conjunto contra neto de acreditación, sin distribuir sobrantes. Historia con base desconocida/anticipos/ajustes exige revisión sin compensación supuesta. cobros_mutex compartido serializa con cobros; unicidades existentes y controles transaccionales impiden doble normal. Snapshot de entrada/fuentes, versión revisada, UUID/actor y auditoría atómica; no reescribir historia ni FC/cobros. Migración nullable conserva anteriores y bloquea rollback con datos nuevos.

- CHG-0028: completar reporte #2 solicitado usando movimientos registrados, sin agregar reglas de anticipos/ajustes/pasivo. Filtro por acreditación bancaria, no período de prestación ni fecha de rendición. Neto/retenciones pertenecen al lote y no se atribuyen automáticamente a FC. Comisión normal vinculada se suma por com_id único; historia con varias imputaciones no duplica ese total. Ante ausencia, mostrar importe por determinar, no cero adeudado ni porcentaje actual. Recibo ausente no se transforma en envío ni nueva tarea.
- CHG-0028: respetar pedido de reutilizar pestaña existente de localhost; no crear nuevas pestañas/sesiones de navegador para verificación. QA sigue aislado de principal y pruebas MySQL destructivas se ejecutan con QA detenido.

- CHG-0029: reporte #3 de auditoría por clínica (Pagado vs. Pendiente) expone lo realmente pagado y el bruto/contexto histórico de FC cobradas sin comisión normal, sin prorratear retenciones ni inventar pasivo adeudado ni completar porcentajes faltantes con el catálogo actual. El rango de fechas filtra exclusivamente rendiciones pagadas mientras pendientes reflejan el estado actual de la clínica incluida.

- CHG-0030: balanza mensual (reporte #5) agrupa por `fac_periodo` sobre importes brutos de facturas FC vigentes (excluyendo NC, `anulada_nc` y `reemplazada`), separando Ambulatorio (`fac_es_institucional = false`) de ETP Institucional (`fac_es_institucional = true`), y Cobrado frente a En auditoría / pendiente. Los netos transferidos, retenciones y fondos sin asignar permanecen en `/reportes/cobros`.

- CHG-0032: usuario confirma que IOMA y Particulares son importes manuales opcionales sumados al total entregado de la hoja (`OS + IOMA + Particulares`), y que los anticipos (`> 0`) y ajustes de saldo (`>= 0`) se registran siempre manualmente con motivo explícito sin compensaciones automáticas sobre comisiones normales.

- CHG-0034: libro maestro `.xlsx` (reporte #1) protege todos los campos de texto libre mediante `DataType::TYPE_STRING` para evitar inyección de fórmulas en Excel, conservando fórmulas reales generadas únicamente por el servidor en saldos, totales y `Resumen Ejecutivo`.
