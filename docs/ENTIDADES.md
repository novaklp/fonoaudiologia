# Entidades e invariantes

| Entidad / tabla | Responsabilidad | Relaciones e invariantes |
|---|---|---|
| Usuario / usuarios | Acceso, rol, cuenta activa | No desactivar al último administrador; password hash excluido de auditoría |
| Configuracion / configuraciones | Parámetros por clave y grupo | No implica que la integración seleccionada esté implementada |
| Clinica / clinicas | Sede y porcentaje actual | Referenciada por pacientes, facturas y liquidaciones; no eliminar si está relacionada |
| ObraSocial / obras_sociales | Cobertura, canales de presentación/recibo y requisitos documentales | Referenciada por pacientes, autorizaciones, facturas y cobros; CUIT normalizado único (11 dígitos), nomenclador > 0..100, 4 canales de presentación (`portal`/`email`/`whatsapp`/`otro`) y requisitos configurables (`os_req_planilla`, `os_req_autorizacion`, `os_req_informe`, `os_req_informe_meses`) |
| Paciente / pacientes | Ficha actual y estado activo/baja | Código interno único asignado por servidor; sede y cobertura existentes; DNI único de 7 a 9 dígitos; sesiones `>= 1` cuando se informa; fecha/motivo al dar de baja con cancelación automática de horarios activos bajo `AgendaLock`; nunca borrar historial |
| ResolucionArancelaria / resoluciones_arancelarias | Valor por sesión y período | Clave código/año/mes única; dinero decimal exacto |
| Factura / facturas | Registro FC/NC externo, período e importes | FK a paciente opcional por ETP, sede, cobertura, resolución y reemplazo; identificador tipo/punto/número normalizado único; FC/NC externas, histórico JSON e importes reales; NC total única por FC, exclusión de cartera y auditoría atómica; originales propios privados; reemplazo con NC total previa, comparación/motivo/fecha/actor, versiones y grafo acíclico; ambos sentidos de navegación; sin transferencia de movimientos |
| Presentacion / presentaciones | Envío y respuesta de auditoría | Pertenece a FC activa; eventos conservados, orden cronológico, estado derivado de última novedad y control de versiones; aprobación no implica cobro |
| CobroBancario / cobros_bancarios | Transferencia, lote, bruto/retención/neto | Cobertura, actor, token y contexto conservado; bruto = neto + retenciones, fecha/hora UTC con fecha local; fondos no imputados visibles; originales privados; sin edición/eliminación |
| CobroImputacion / cobro_imputaciones | Asignación de importe a factura | Selección 1:N de FC completas sin pagos previos; importe completo calculado por servidor, cobertura y fondos suficientes; bloqueo/UUID/actor/auditoría; marca FC cobrada. Historia de parciales anteriores consultable, no nuevas asignaciones |
| ReciboCobro / recibos_cobro | Seguimiento del recibo requerido | Tareas de imputaciones completas, plazo histórico y adjuntos privados. Envío/confirmación manual mediante eventos, sin alterar contabilidad. No equivale a presentación de factura |
| ReciboEvento / recibos_eventos | Hecho externo de envío, confirmación o reapertura | Recibo 1:N eventos y usuario 1:N eventos; UUID único, fecha/canal/destino/observación; estados `enviado`/`confirmado`/`reabierto`; historial inmutable en modelo y triggers (`rce_no_update`, `rce_no_delete`), idempotencia y auditoría atómica |
| LiquidacionClinica / liquidaciones_clinicas | Cabecera de rendición a sede | Rendición normal o especial con actor FK, UUID único, clínica/entrada históricas; detalles y originales privados; agregados manuales opcionales `liq_ioma_incluido` y `liq_particulares_incluido` sumados exactamente al total entregado |
| ComisionDetalle / comisiones_detalle | Normal, anticipo o ajuste | Unicidad normal por paciente/período y por factura mediante columnas generadas; comisión individual completa, rendición por selección (6/8). Base neta manual, porcentaje histórico y referencia exacta; final manual completo. Anticipos (`anticipada > 0`) y ajustes (`ajuste_saldo >= 0`) manuales con motivo obligatorio, sin compensación automática |
| NotificacionSistema / notificaciones_sistema | Alertas y lectura | Referencia polimórfica por tipo/id; sin FK polimórfica física |
| AuditoriaLog / auditoria_logs | Trazabilidad de altas y cambios | FK a actor opcional; identidad genérica de entidad; UPDATE/DELETE bloqueados por triggers |
| Autorizacion / autorizaciones | Respaldo y validación de prestaciones | Paciente 1:N autorizaciones; cobertura y vigencia propias; carga manual/confirmada separada; revisor y fecha al validar; renovación por FK a antecedente; corrección con motivo e historia auditada; originales adjuntos desde documentos del paciente; OCR pendiente |
| HorarioPaciente / horarios_paciente | Franja semanal recurrente de atención | Paciente, sede y autorización opcional del mismo paciente; día ISO, hora civil, 30/45/60 minutos y vigencia; sin superposición global en ocurrencias compartidas; motivo e historial al editar/cancelar; no representa asistencia |
| DocumentoPeriodo / documentos_periodo | Archivo e identificación por período | Paciente y autor; autorización opcional del mismo paciente, obligatoria para original anual sin período; otros tipos requieren mes; MediaLibrary privado, hash/contexto, token de carga e historial; originales conservados |
| PrivateMedia / media | Infraestructura de originales de MediaLibrary | Vínculo polimórfico a `DocumentoPeriodo`, `Factura`, `CobroBancario`, `ReciboCobro` o `LiquidacionClinica` validado por servicio y controlador; columnas oficiales por excepción aprobada (`CHG-0007`); disco privado y UUID; descarga autenticada con verificación SHA-256 |
| IaConversacion / ia_conversaciones | Conversación del asistente futuro | Usuario; no autoriza mutaciones automáticas |
| IaMensaje / ia_mensajes | Mensajes del asistente futuro | FK a conversación; herramienta tipada y confirmación pendientes |

Las claves físicas y nulabilidad se documentan desde MySQL en BASE_DE_DATOS.md. DER.md contiene las cardinalidades físicas. Esta tabla explica el dominio; no declara que todos sus servicios o pantallas estén implementados.

CHG-0014: el detalle de CobroBancario deriva la fecha límite de recibo desde su contexto histórico y acreditación con hora. No es una nueva columna ni un estado de ReciboCobro; no implica entrega. Relaciones y esquema existentes permanecen intactos.

CHG-0016: salto cronológico es una proyección de lectura de Factura + CobroImputacion, no otra entidad física. Una FC exigible con saldo pendiente y otra posterior del mismo paciente cobrada con imputación completa produce una alerta. No se aplica a institucionales. NotificacionSistema continúa reservada para un circuito futuro, sin estados de lectura asumidos.

CHG-0017: ReciboCobro pasa de entidad reservada a tarea automática para nuevas imputaciones completas con requisito histórico explícito. Una por (rec_cob_id,rec_fac_id), auditoría atómica con el cobro, estado sin_solicitud y fechas de solicitud/envío nulas. Plazo histórico desde acreditación en horas corridas, NULL cuando no puede determinarse. FC institucional admite recibo sin paciente ficticio. Consulta e historial habilitados; emisión/entrega/adjuntos siguen pendientes.

CHG-0018: ObraSocial incorpora os_recibo_canal, os_recibo_destino y os_recibo_instrucciones nullable. CobroBancario conserva copia histórica al registrarse; ReciboCobro consulta esa copia mediante su FK existente. El requisito false sigue evitando tareas; las condiciones de entrega no sustituyen el requisito ni el plazo. No cambia cardinalidad.

CHG-0019: ReciboCobro conserva múltiples originales privados a través de la relación polimórfica de media, sin nuevas FK físicas. Administrador adjunta; profesional consulta/descarga. Cada carga mantiene nombre original/hash/actor/token y evento adjunto_recibo. Adjuntar no cambia rec_estado, rec_fecha_envio ni saldos. El usuario confirma preparación externa del recibo; plantillas se diseñarán después.

CHG-0020: cartera pendiente es una proyección de Factura + CobroImputacion + contexto histórico. No otra entidad persistida. Paciente tiene muchas FC, agrupadas incluso si cambia de cobertura; institucionales sin paciente se separan por clínica/cobertura. Portal/email son datos actuales de ObraSocial, explícitamente identificados. Cobro completo/NC total retiran deuda según scopes y ledger vigentes, sin modificar documentos históricos al consultar.

CHG-0021: bandeja de recibos es proyección derivada de ReciboCobro; solo sin_solicitud/solicitado entran en avisos de plazo. enviado/confirmado no producen aviso aunque su fecha límite sea pasada/nula. Plazo NULL se conserva como desconocido por revisar, sin inferencia de incumplimiento ni sustitución desde ObraSocial. No nueva entidad/notificación persistida.


## CHG-0025 — novedades e informes
Presentacion.pre_estado_portal admite enviada/recibida además de estados previos. Fecha/canal/destino/detalle registran comprobaciones humanas; no implican cobro. Factura.ultimaPresentacion selecciona fecha máxima e ID máximo como desempate. DocumentoPeriodo.doc_tipo admite informe con período de referencia, autorización opcional y originales privados; no calcula vencimiento semestral. Clínica mantiene porcentaje actual configurable 0..100 y alta precargada 0.00; no modifica porcentajes históricos.


## CHG-0027 — rendición normal y originales
LiquidacionClinica: clínica 1:N rendiciones; usuario 1:N rendiciones (nullable para historia previa), UUID global único, contexto conservado. ComisionDetalle: rendición 1:N detalles e imputación 1:N detalles (FK nullable para antecedentes), base neta DECIMAL(12,2), porcentaje DECIMAL(5,2) y snapshot JSON con referencia exacta como cadena. Unicidad normal por FC y paciente/período existente intacta. Esperado/pagado nuevos contienen el final manual acordado completo, no la referencia porcentual. No completa datos históricos desconocidos.

MediaLibrary conserva originales privados opcionales de LiquidacionClinica con actor/token/hash/nombre en custom_properties y auditoría atómica. Relación polimórfica validada en servicio/controlador, sin FK física de media. Nombre de clínica del nuevo snapshot; antecedentes sin snapshot rotulan nombre actual. No modifica importes anteriores, FC ni acreditaciones.

## CHG-0028 — proyección de seguimiento
El reporte no agrega entidad ni FK. Agrupa CobroBancario 1:N CobroImputacion → Factura, ComisionDetalle → LiquidacionClinica y ReciboCobro por par cobro/FC. Cada comisión normal se totaliza una sola vez por ID entre las FC vinculadas. Se distingue vínculo exacto com_imp_id de registro histórico por factura sin atribución a esa imputación. Ausencia de comisión no equivale a pasivo conocido; requisito de recibo ausente/false/true se interpreta desde snapshot y no catálogo actual. Historia de movimientos permanece visible aunque FC luego tenga otro estado; no es cartera exigible ni balance.

## CHG-0029 — proyección de auditoría por clínica
Sin entidades ni FK nuevas. Agrupa por Clinica las rendiciones reales (`LiquidacionClinica` con `ComisionDetalle`) y las FC cobradas completas elegibles/en revisión sin comisión normal (`Factura` + `CobroImputacion` + `CobroBancario`). Distingue catálogo actual de porcentaje histórico conservado en `fac_contexto` y no estima importe adeudado donde el acuerdo final es manual.

## CHG-0030 — proyección de balanza mensual
Sin entidades ni FK nuevas. Agrega por `fac_periodo` las facturas `FC` vigentes (`Factura` + `CobroImputacion`) separadas por `fac_es_institucional`, cuantificando cobrado efectivo y saldo pendiente en auditoría en centavos exactos, excluyendo NC/anuladas/reemplazadas.

## CHG-0032 — IOMA/Particulares, anticipos y ajustes manuales
Sin cambios de esquema. `LiquidacionClinica` utiliza `liq_ioma_incluido` y `liq_particulares_incluido` sumados al `liq_monto_entregado`, y `liq_contexto` conserva tipo y motivo cuando aplica. `ComisionDetalle` utiliza `com_tipo` (`anticipada`, `ajuste_saldo`) con `com_contexto.reason` y sin compensar automáticamente la unicidad normal.

## CHG-0034 — proyección de libro maestro Excel
Sin entidades ni FK nuevas. Proyecta cinco hojas consolidadas a partir de `Factura` (vigentes ambulatorias y ETP), `CobroBancario`/`CobroImputacion` y `LiquidacionClinica`/`ComisionDetalle`.

## Máquinas de estado y relaciones polimórficas consolidadas (CHG-0044)

### Estados vigentes por entidad
| Entidad | Columna | Valores reales en esquema | Reglas de transición principales |
|---|---|---|---|
| `Paciente` | `pac_estado` | `activo`, `baja` | Pasar a `baja` exige fecha y motivo y cancela automáticamente sus `HorarioPaciente` activos bajo `AgendaLock`. Reactivar conserva historial. |
| `Autorizacion` | `aut_estado` | `pendiente`, `validada`, `vencida`, `reemplazada` | `pendiente` → `validada` captura snapshot completo de paciente/cobertura/afiliado. Renovación enlaza `aut_renueva_id`. |
| `HorarioPaciente` | `hor_estado` | `activo`, `cancelado` | Cancelación libera la franja conservando historial y motivo; cierre por fecha reduce vigencia sin borrar. |
| `Factura` | `fac_tipo` / `fac_estado` | Tipo: `FC`, `NC` · Estado: `emitida`, `presentada`, `observada`, `aprobada`, `cobrada`, `anulada_nc`, `reemplazada` | `FC` avanza por `Presentacion` (`presentada`/`observada`/`aprobada`), pasa a `cobrada` con imputación completa (y vuelve a estado previo si se desimputa), pasa a `anulada_nc` con NC total única, y solo desde `anulada_nc` admite vínculo `reemplazada` (`CHG-0040`). |
| `Presentacion` | `pre_estado_portal` / `pre_canal` | Estado: `enviada`, `recibida`, `en_auditoria`, `observada`, `aprobada` · Canal: `portal`, `email`, `whatsapp`, `otro` | Eventos append-only; la última novedad por fecha/ID determina el estado visible de la FC. |
| `ReciboCobro` | `rec_estado` | `sin_solicitud`, `solicitado`, `enviado`, `confirmado` | Se crea en `sin_solicitud` ("Pendiente de envío"). Pasa a `enviado` y luego `confirmado` mediante `ReciboEvento`. Un `confirmado` puede reabrirse a `enviado` (`rce_estado = 'reabierto'`). |
| `ComisionDetalle` | `com_tipo` | `normal`, `anticipada`, `ajuste_saldo` | Solo `normal` activa unicidad por factura y por paciente/período vía columnas generadas. |

### Relaciones polimórficas y referencias lógicas (sin FK física)
- **`media` (`model_type`, `model_id`)**: vincula originales privados a `DocumentoPeriodo`, `Factura`, `CobroBancario`, `ReciboCobro` y `LiquidacionClinica`. Cada propietario tiene su servicio de carga y controlador autenticado dedicado.
- **`auditoria_logs` (`aud_entidad`, `aud_entidad_id`)**: trazabilidad inmutable de todas las entidades de dominio (`UPDATE`/`DELETE` bloqueados por triggers `aud_no_update` y `aud_no_delete`).
- **`notificaciones_sistema` (`not_referencia_tipo`, `not_referencia_id`)**: reservada para circuito futuro.

Para el detalle completo de columnas, tipos, defaults, índices y FK físicas consultar `BASE_DE_DATOS.md` y `DER.md`.
