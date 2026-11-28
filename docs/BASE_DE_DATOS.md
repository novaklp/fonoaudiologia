# Base de datos — esquema real

Generado el 21/11/2026 20:30 (America/Buenos_Aires) mediante tools/generate-context.php. Solo metadatos: no contiene registros ni secretos.

Motor comprobado: MySQL 8.4.13. No confundir una tabla disponible con una funcionalidad implementada.

## usuarios

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| usu_id | bigint unsigned | No | — | No |
| usu_nombre | varchar(255) | No | — | No |
| usu_email | varchar(255) | No | — | No |
| usu_password | varchar(255) | No | — | No |
| usu_rol | enum('admin','profesional') | No | — | No |
| usu_activo | tinyint(1) | No | 0 | No |
| usu_remember_token | varchar(255) | Sí | — | No |
| usu_created_at | timestamp | Sí | — | No |
| usu_updated_at | timestamp | Sí | — | No |

Índices:

- primary (usu_id) — PRIMARY
- usuarios_usu_email_unique (usu_email) — UNIQUE

Relaciones físicas:

- Sin FK salientes.

## configuraciones

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| cfg_id | bigint unsigned | No | — | No |
| cfg_clave | varchar(255) | No | — | No |
| cfg_valor | text | Sí | — | No |
| cfg_grupo | enum('fiscal','notificaciones','comisiones','sistema') | No | — | No |
| cfg_descripcion | text | Sí | — | No |
| cfg_updated_at | timestamp | Sí | — | No |

Índices:

- configuraciones_cfg_clave_unique (cfg_clave) — UNIQUE
- primary (cfg_id) — PRIMARY

Relaciones físicas:

- Sin FK salientes.

## clinicas

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| cli_id | bigint unsigned | No | — | No |
| cli_nombre | varchar(255) | No | — | No |
| cli_porcentaje_comision | decimal(5,2) | No | — | No |
| cli_email | varchar(255) | Sí | — | No |
| cli_es_propio | tinyint(1) | No | 0 | No |
| cli_notas | text | Sí | — | No |
| cli_created_at | timestamp | Sí | — | No |
| cli_updated_at | timestamp | Sí | — | No |

Índices:

- clinicas_cli_nombre_unique (cli_nombre) — UNIQUE
- primary (cli_id) — PRIMARY

Relaciones físicas:

- Sin FK salientes.

## obras_sociales

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| os_id | bigint unsigned | No | — | No |
| os_nombre | varchar(255) | No | — | No |
| os_cuit | varchar(255) | Sí | — | No |
| os_portal_url | varchar(255) | Sí | — | No |
| os_email_facturacion | varchar(255) | Sí | — | No |
| os_requiere_recibo | tinyint(1) | No | 0 | No |
| os_plazo_recibo_horas | int unsigned | Sí | — | No |
| os_porcentaje_facturacion | decimal(5,2) | No | — | No |
| os_retencion_estimada_pct | decimal(5,2) | Sí | — | No |
| os_reglas_facturacion | text | Sí | — | No |
| os_created_at | timestamp | Sí | — | No |
| os_updated_at | timestamp | Sí | — | No |
| os_recibo_canal | enum('portal','email') | Sí | — | No |
| os_recibo_destino | varchar(255) | Sí | — | No |
| os_recibo_instrucciones | text | Sí | — | No |

Índices:

- obras_sociales_os_nombre_unique (os_nombre) — UNIQUE
- primary (os_id) — PRIMARY

Relaciones físicas:

- Sin FK salientes.

## pacientes

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| pac_id | bigint unsigned | No | — | No |
| pac_codigo | varchar(255) | No | — | No |
| pac_nombre_completo | varchar(255) | No | — | No |
| pac_dni | varchar(255) | No | — | No |
| pac_numero_afiliado | varchar(255) | Sí | — | No |
| pac_cli_id | bigint unsigned | No | — | No |
| pac_os_id | bigint unsigned | No | — | No |
| pac_sesiones_autorizadas | int unsigned | Sí | — | No |
| pac_estado | enum('activo','baja') | No | — | No |
| pac_nota_estado | text | Sí | — | No |
| pac_fecha_baja | date | Sí | — | No |
| pac_created_at | timestamp | Sí | — | No |
| pac_updated_at | timestamp | Sí | — | No |

Índices:

- pacientes_pac_cli_id_foreign (pac_cli_id)
- pacientes_pac_codigo_unique (pac_codigo) — UNIQUE
- pacientes_pac_dni_unique (pac_dni) — UNIQUE
- pacientes_pac_os_id_foreign (pac_os_id)
- primary (pac_id) — PRIMARY

Relaciones físicas:

- pac_cli_id → clinicas(cli_id); ON DELETE restrict; ON UPDATE no action.
- pac_os_id → obras_sociales(os_id); ON DELETE restrict; ON UPDATE no action.

## resoluciones_arancelarias

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| res_id | bigint unsigned | No | — | No |
| res_codigo | varchar(255) | No | — | No |
| res_anio | int unsigned | No | — | No |
| res_mes | int unsigned | No | — | No |
| res_valor_sesion | decimal(12,2) | No | — | No |
| res_vigente_desde | date | No | — | No |
| res_created_at | timestamp | Sí | — | No |
| res_updated_at | timestamp | Sí | — | No |

Índices:

- primary (res_id) — PRIMARY
- resoluciones_arancelarias_res_codigo_res_anio_res_mes_unique (res_codigo, res_anio, res_mes) — UNIQUE

Relaciones físicas:

- Sin FK salientes.

## facturas

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| fac_id | bigint unsigned | No | — | No |
| fac_pac_id | bigint unsigned | Sí | — | No |
| fac_cli_id | bigint unsigned | No | — | No |
| fac_os_id | bigint unsigned | No | — | No |
| fac_res_id | bigint unsigned | Sí | — | No |
| fac_tipo | enum('FC','NC') | No | — | No |
| fac_punto_venta | varchar(255) | No | — | No |
| fac_numero | varchar(255) | No | — | No |
| fac_cae | varchar(255) | Sí | — | No |
| fac_cae_vencimiento | date | Sí | — | No |
| fac_fecha_emision | date | No | — | No |
| fac_periodo | varchar(255) | No | — | No |
| fac_sesiones | int unsigned | No | — | No |
| fac_valor_unitario | decimal(12,2) | No | — | No |
| fac_importe_bruto | decimal(12,2) | No | — | No |
| fac_porcentaje_aplicado | decimal(5,2) | No | — | No |
| fac_es_institucional | tinyint(1) | No | 0 | No |
| fac_estado | enum('emitida','presentada','observada','aprobada','cobrada','anulada_nc','reemplazada') | No | — | No |
| fac_reemplazada_por_id | bigint unsigned | Sí | — | No |
| fac_observaciones | text | Sí | — | No |
| fac_created_at | timestamp | Sí | — | No |
| fac_updated_at | timestamp | Sí | — | No |
| fac_aut_id | bigint unsigned | Sí | — | No |
| fac_doc_id | bigint unsigned | Sí | — | No |
| fac_nc_de_id | bigint unsigned | Sí | — | No |
| fac_contexto | json | Sí | — | No |
| fac_descripcion | text | Sí | — | No |
| fac_carga_id | char(36) | Sí | — | No |
| fac_usu_id | bigint unsigned | Sí | — | No |
| fac_reemplazo_motivo | text | Sí | — | No |
| fac_reemplazo_at | timestamp | Sí | — | No |
| fac_reemplazo_usu_id | bigint unsigned | Sí | — | No |

Índices:

- facturas_fac_aut_id_foreign (fac_aut_id)
- facturas_fac_carga_id_unique (fac_carga_id) — UNIQUE
- facturas_fac_cli_id_foreign (fac_cli_id)
- facturas_fac_doc_id_foreign (fac_doc_id)
- facturas_fac_nc_de_id_unique (fac_nc_de_id) — UNIQUE
- facturas_fac_os_id_foreign (fac_os_id)
- facturas_fac_pac_id_fac_periodo_index (fac_pac_id, fac_periodo)
- facturas_fac_reemplazada_por_id_foreign (fac_reemplazada_por_id)
- facturas_fac_reemplazo_usu_id_foreign (fac_reemplazo_usu_id)
- facturas_fac_res_id_foreign (fac_res_id)
- facturas_fac_tipo_fac_punto_venta_fac_numero_unique (fac_tipo, fac_punto_venta, fac_numero) — UNIQUE
- facturas_fac_usu_id_foreign (fac_usu_id)
- primary (fac_id) — PRIMARY

Relaciones físicas:

- fac_aut_id → autorizaciones(aut_id); ON DELETE restrict; ON UPDATE no action.
- fac_cli_id → clinicas(cli_id); ON DELETE restrict; ON UPDATE no action.
- fac_doc_id → documentos_periodo(doc_id); ON DELETE restrict; ON UPDATE no action.
- fac_nc_de_id → facturas(fac_id); ON DELETE restrict; ON UPDATE no action.
- fac_os_id → obras_sociales(os_id); ON DELETE restrict; ON UPDATE no action.
- fac_pac_id → pacientes(pac_id); ON DELETE restrict; ON UPDATE no action.
- fac_reemplazada_por_id → facturas(fac_id); ON DELETE restrict; ON UPDATE no action.
- fac_reemplazo_usu_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.
- fac_res_id → resoluciones_arancelarias(res_id); ON DELETE restrict; ON UPDATE no action.
- fac_usu_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.

## presentaciones

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| pre_id | bigint unsigned | No | — | No |
| pre_fac_id | bigint unsigned | No | — | No |
| pre_fecha | datetime | No | — | No |
| pre_canal | enum('portal','email') | No | — | No |
| pre_destino | varchar(255) | No | — | No |
| pre_estado_portal | enum('en_auditoria','observada','aprobada','enviada','recibida') | No | — | No |
| pre_observacion | text | Sí | — | No |
| pre_created_at | timestamp | Sí | — | No |
| pre_updated_at | timestamp | Sí | — | No |

Índices:

- presentaciones_pre_fac_id_foreign (pre_fac_id)
- primary (pre_id) — PRIMARY

Relaciones físicas:

- pre_fac_id → facturas(fac_id); ON DELETE restrict; ON UPDATE no action.

## cobros_bancarios

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| cob_id | bigint unsigned | No | — | No |
| cob_os_id | bigint unsigned | No | — | No |
| cob_banco | varchar(255) | No | — | No |
| cob_fecha_acreditacion | date | No | — | No |
| cob_op_numero | varchar(255) | No | — | No |
| cob_referencia_lote | varchar(255) | Sí | — | No |
| cob_importe_bruto_liquidado | decimal(12,2) | No | — | No |
| cob_retenciones | decimal(12,2) | No | — | No |
| cob_importe_neto_acreditado | decimal(12,2) | No | — | No |
| cob_observaciones | text | Sí | — | No |
| cob_created_at | timestamp | Sí | — | No |
| cob_updated_at | timestamp | Sí | — | No |
| cob_carga_id | char(36) | Sí | — | No |
| cob_usu_id | bigint unsigned | Sí | — | No |
| cob_acreditado_at | timestamp | Sí | — | No |
| cob_contexto | json | Sí | — | No |

Índices:

- cobros_bancarios_cob_carga_id_unique (cob_carga_id) — UNIQUE
- cobros_bancarios_cob_os_id_foreign (cob_os_id)
- cobros_bancarios_cob_usu_id_foreign (cob_usu_id)
- primary (cob_id) — PRIMARY

Relaciones físicas:

- cob_os_id → obras_sociales(os_id); ON DELETE restrict; ON UPDATE no action.
- cob_usu_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.

## cobro_imputaciones

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| imp_id | bigint unsigned | No | — | No |
| imp_cob_id | bigint unsigned | No | — | No |
| imp_fac_id | bigint unsigned | No | — | No |
| imp_monto_asignado | decimal(12,2) | No | — | No |
| imp_created_at | timestamp | Sí | — | No |
| imp_carga_id | char(36) | Sí | — | No |
| imp_usu_id | bigint unsigned | Sí | — | No |
| imp_contexto | json | Sí | — | No |

Índices:

- cobro_imputaciones_imp_carga_id_index (imp_carga_id)
- cobro_imputaciones_imp_cob_id_foreign (imp_cob_id)
- cobro_imputaciones_imp_fac_id_foreign (imp_fac_id)
- cobro_imputaciones_imp_usu_id_foreign (imp_usu_id)
- imputacion_solicitud_factura_unique (imp_carga_id, imp_fac_id) — UNIQUE
- primary (imp_id) — PRIMARY

Relaciones físicas:

- imp_cob_id → cobros_bancarios(cob_id); ON DELETE restrict; ON UPDATE no action.
- imp_fac_id → facturas(fac_id); ON DELETE restrict; ON UPDATE no action.
- imp_usu_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.

## recibos_cobro

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| rec_id | bigint unsigned | No | — | No |
| rec_fac_id | bigint unsigned | No | — | No |
| rec_cob_id | bigint unsigned | No | — | No |
| rec_estado | enum('sin_solicitud','solicitado','enviado','confirmado') | No | — | No |
| rec_fecha_solicitud | datetime | Sí | — | No |
| rec_fecha_limite | datetime | Sí | — | No |
| rec_fecha_envio | datetime | Sí | — | No |
| rec_observaciones | text | Sí | — | No |
| rec_created_at | timestamp | Sí | — | No |
| rec_updated_at | timestamp | Sí | — | No |

Índices:

- primary (rec_id) — PRIMARY
- rec_cobro_factura_unique (rec_cob_id, rec_fac_id) — UNIQUE
- rec_estado_limite_index (rec_estado, rec_fecha_limite)
- recibos_cobro_rec_fac_id_foreign (rec_fac_id)

Relaciones físicas:

- rec_cob_id → cobros_bancarios(cob_id); ON DELETE restrict; ON UPDATE no action.
- rec_fac_id → facturas(fac_id); ON DELETE restrict; ON UPDATE no action.

## recibos_eventos

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| rce_id | bigint unsigned | No | — | No |
| rce_rec_id | bigint unsigned | No | — | No |
| rce_usu_id | bigint unsigned | No | — | No |
| rce_carga_id | char(36) | No | — | No |
| rce_estado | enum('enviado','confirmado') | No | — | No |
| rce_fecha | datetime | No | — | No |
| rce_canal | enum('portal','email') | No | — | No |
| rce_destino | varchar(255) | No | — | No |
| rce_observaciones | text | Sí | — | No |
| rce_created_at | timestamp | Sí | — | No |

Índices:

- primary (rce_id) — PRIMARY
- recibos_eventos_historia_index (rce_rec_id, rce_fecha, rce_id)
- recibos_eventos_rce_carga_id_unique (rce_carga_id) — UNIQUE
- recibos_eventos_rce_usu_id_foreign (rce_usu_id)

Relaciones físicas:

- rce_rec_id → recibos_cobro(rec_id); ON DELETE restrict; ON UPDATE no action.
- rce_usu_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.

## liquidaciones_clinicas

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| liq_id | bigint unsigned | No | — | No |
| liq_cli_id | bigint unsigned | No | — | No |
| liq_fecha_rendicion | date | No | — | No |
| liq_referencia_hoja | varchar(255) | Sí | — | No |
| liq_monto_entregado | decimal(12,2) | No | — | No |
| liq_ioma_incluido | decimal(12,2) | No | — | No |
| liq_particulares_incluido | decimal(12,2) | No | — | No |
| liq_observaciones | text | Sí | — | No |
| liq_created_at | timestamp | Sí | — | No |
| liq_updated_at | timestamp | Sí | — | No |
| liq_carga_id | char(36) | Sí | — | No |
| liq_usu_id | bigint unsigned | Sí | — | No |
| liq_contexto | json | Sí | — | No |

Índices:

- liquidaciones_clinicas_liq_carga_id_unique (liq_carga_id) — UNIQUE
- liquidaciones_clinicas_liq_cli_id_foreign (liq_cli_id)
- liquidaciones_clinicas_liq_usu_id_foreign (liq_usu_id)
- primary (liq_id) — PRIMARY

Relaciones físicas:

- liq_cli_id → clinicas(cli_id); ON DELETE restrict; ON UPDATE no action.
- liq_usu_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.

## comisiones_detalle

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| com_id | bigint unsigned | No | — | No |
| com_liq_id | bigint unsigned | No | — | No |
| com_fac_id | bigint unsigned | No | — | No |
| com_pac_id | bigint unsigned | Sí | — | No |
| com_periodo | varchar(255) | No | — | No |
| com_monto_esperado | decimal(12,2) | No | — | No |
| com_monto_pagado | decimal(12,2) | No | — | No |
| com_tipo | enum('normal','anticipada','ajuste_saldo') | No | — | No |
| com_created_at | timestamp | Sí | — | No |
| com_normal_pac_id | bigint unsigned | Sí | — | Sí |
| com_normal_periodo | varchar(255) | Sí | — | Sí |
| com_normal_fac_id | bigint unsigned | Sí | — | Sí |
| com_imp_id | bigint unsigned | Sí | — | No |
| com_base_neta | decimal(12,2) | Sí | — | No |
| com_porcentaje | decimal(5,2) | Sí | — | No |
| com_contexto | json | Sí | — | No |

Índices:

- com_normal_paciente_periodo_unique (com_normal_pac_id, com_normal_periodo) — UNIQUE
- comisiones_detalle_com_fac_id_foreign (com_fac_id)
- comisiones_detalle_com_imp_id_foreign (com_imp_id)
- comisiones_detalle_com_liq_id_foreign (com_liq_id)
- comisiones_detalle_com_normal_fac_id_unique (com_normal_fac_id) — UNIQUE
- comisiones_detalle_com_pac_id_foreign (com_pac_id)
- primary (com_id) — PRIMARY

Relaciones físicas:

- com_fac_id → facturas(fac_id); ON DELETE restrict; ON UPDATE no action.
- com_imp_id → cobro_imputaciones(imp_id); ON DELETE restrict; ON UPDATE no action.
- com_liq_id → liquidaciones_clinicas(liq_id); ON DELETE restrict; ON UPDATE no action.
- com_pac_id → pacientes(pac_id); ON DELETE restrict; ON UPDATE no action.

## notificaciones_sistema

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| not_id | bigint unsigned | No | — | No |
| not_tipo | enum('recibo_vence','salto_cronologico','factura_observada','cae_vence') | No | — | No |
| not_titulo | varchar(255) | No | — | No |
| not_mensaje | text | No | — | No |
| not_leida | tinyint(1) | No | 0 | No |
| not_referencia_tipo | varchar(255) | Sí | — | No |
| not_referencia_id | int unsigned | Sí | — | No |
| not_created_at | timestamp | Sí | — | No |

Índices:

- primary (not_id) — PRIMARY

Relaciones físicas:

- Sin FK salientes.

## auditoria_logs

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| aud_id | bigint unsigned | No | — | No |
| aud_usu_id | bigint unsigned | Sí | — | No |
| aud_entidad | varchar(255) | No | — | No |
| aud_entidad_id | int unsigned | No | — | No |
| aud_accion | varchar(255) | No | — | No |
| aud_valores_anteriores | json | Sí | — | No |
| aud_valores_nuevos | json | Sí | — | No |
| aud_created_at | timestamp | Sí | — | No |

Índices:

- auditoria_logs_aud_usu_id_foreign (aud_usu_id)
- primary (aud_id) — PRIMARY

Relaciones físicas:

- aud_usu_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.

## ia_conversaciones

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| iac_id | bigint unsigned | No | — | No |
| iac_usu_id | bigint unsigned | No | — | No |
| iac_titulo | varchar(255) | No | — | No |
| iac_created_at | timestamp | Sí | — | No |
| iac_updated_at | timestamp | Sí | — | No |

Índices:

- ia_conversaciones_iac_usu_id_foreign (iac_usu_id)
- primary (iac_id) — PRIMARY

Relaciones físicas:

- iac_usu_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.

## ia_mensajes

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| iam_id | bigint unsigned | No | — | No |
| iam_iac_id | bigint unsigned | No | — | No |
| iam_rol | varchar(255) | No | — | No |
| iam_contenido | text | No | — | No |
| iam_created_at | timestamp | Sí | — | No |

Índices:

- ia_mensajes_iam_iac_id_foreign (iam_iac_id)
- primary (iam_id) — PRIMARY

Relaciones físicas:

- iam_iac_id → ia_conversaciones(iac_id); ON DELETE restrict; ON UPDATE no action.

## autorizaciones

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| aut_id | bigint unsigned | No | — | No |
| aut_pac_id | bigint unsigned | No | — | No |
| aut_os_id | bigint unsigned | No | — | No |
| aut_vigente_desde | date | Sí | — | No |
| aut_vigente_hasta | date | Sí | — | No |
| aut_datos_extraidos | json | Sí | — | No |
| aut_datos_confirmados | json | Sí | — | No |
| aut_estado | enum('pendiente_validacion','validada') | No | — | No |
| aut_validada_por_id | bigint unsigned | Sí | — | No |
| aut_validada_at | datetime | Sí | — | No |
| aut_created_at | timestamp | Sí | — | No |
| aut_updated_at | timestamp | Sí | — | No |
| aut_numero | varchar(255) | Sí | — | No |
| aut_datos_cargados | json | Sí | — | No |
| aut_motivo_revision | text | Sí | — | No |
| aut_renueva_id | bigint unsigned | Sí | — | No |

Índices:

- aut_paciente_vigencia_index (aut_pac_id, aut_vigente_desde, aut_vigente_hasta)
- autorizaciones_aut_os_id_foreign (aut_os_id)
- autorizaciones_aut_renueva_id_foreign (aut_renueva_id)
- autorizaciones_aut_validada_por_id_foreign (aut_validada_por_id)
- primary (aut_id) — PRIMARY

Relaciones físicas:

- aut_os_id → obras_sociales(os_id); ON DELETE restrict; ON UPDATE no action.
- aut_pac_id → pacientes(pac_id); ON DELETE restrict; ON UPDATE no action.
- aut_renueva_id → autorizaciones(aut_id); ON DELETE restrict; ON UPDATE no action.
- aut_validada_por_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.

## documentos_periodo

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| doc_id | bigint unsigned | No | — | No |
| doc_pac_id | bigint unsigned | No | — | No |
| doc_periodo | varchar(255) | Sí | — | No |
| doc_tipo | enum('factura','asistencia','autorizacion','otro','informe') | No | — | No |
| doc_aut_id | bigint unsigned | Sí | — | No |
| doc_nombre_original | varchar(255) | No | — | No |
| doc_ruta_privada | varchar(255) | No | — | No |
| doc_sha256 | varchar(255) | No | — | No |
| doc_usu_id | bigint unsigned | No | — | No |
| doc_created_at | timestamp | Sí | — | No |
| doc_updated_at | timestamp | Sí | — | No |
| doc_contexto | json | Sí | — | No |
| doc_observaciones | text | Sí | — | No |
| doc_carga_id | char(36) | Sí | — | No |

Índices:

- documentos_busqueda_index (doc_pac_id, doc_periodo, doc_tipo)
- documentos_periodo_doc_aut_id_foreign (doc_aut_id)
- documentos_periodo_doc_carga_id_unique (doc_carga_id) — UNIQUE
- documentos_periodo_doc_usu_id_foreign (doc_usu_id)
- primary (doc_id) — PRIMARY

Relaciones físicas:

- doc_aut_id → autorizaciones(aut_id); ON DELETE restrict; ON UPDATE no action.
- doc_pac_id → pacientes(pac_id); ON DELETE restrict; ON UPDATE no action.
- doc_usu_id → usuarios(usu_id); ON DELETE restrict; ON UPDATE no action.

## horarios_paciente

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| hor_id | bigint unsigned | No | — | No |
| hor_pac_id | bigint unsigned | No | — | No |
| hor_cli_id | bigint unsigned | No | — | No |
| hor_aut_id | bigint unsigned | Sí | — | No |
| hor_dia | tinyint unsigned | No | — | No |
| hor_inicio | time | No | — | No |
| hor_fin | time | No | — | No |
| hor_duracion | tinyint unsigned | No | — | No |
| hor_desde | date | No | — | No |
| hor_hasta | date | No | — | No |
| hor_estado | enum('activo','cancelado') | No | activo | No |
| hor_notas | text | Sí | — | No |
| hor_motivo | text | Sí | — | No |
| hor_created_at | timestamp | Sí | — | No |
| hor_updated_at | timestamp | Sí | — | No |

Índices:

- horarios_conflictos_index (hor_estado, hor_dia, hor_desde, hor_hasta)
- horarios_paciente_hor_aut_id_foreign (hor_aut_id)
- horarios_paciente_hor_cli_id_foreign (hor_cli_id)
- horarios_paciente_index (hor_pac_id, hor_desde)
- primary (hor_id) — PRIMARY

Relaciones físicas:

- hor_aut_id → autorizaciones(aut_id); ON DELETE restrict; ON UPDATE no action.
- hor_cli_id → clinicas(cli_id); ON DELETE restrict; ON UPDATE no action.
- hor_pac_id → pacientes(pac_id); ON DELETE restrict; ON UPDATE no action.

## media

| Columna | Tipo | Nulo | Default | Generada |
|---|---|---|---|---|
| id | bigint unsigned | No | — | No |
| model_type | varchar(255) | No | — | No |
| model_id | bigint unsigned | No | — | No |
| uuid | char(36) | Sí | — | No |
| collection_name | varchar(255) | No | — | No |
| name | varchar(255) | No | — | No |
| file_name | varchar(255) | No | — | No |
| mime_type | varchar(255) | Sí | — | No |
| disk | varchar(255) | No | — | No |
| conversions_disk | varchar(255) | Sí | — | No |
| size | bigint unsigned | No | — | No |
| manipulations | json | No | — | No |
| custom_properties | json | No | — | No |
| generated_conversions | json | No | — | No |
| responsive_images | json | No | — | No |
| order_column | int unsigned | Sí | — | No |
| created_at | timestamp | Sí | — | No |
| updated_at | timestamp | Sí | — | No |

Índices:

- media_model_type_model_id_index (model_type, model_id)
- media_order_column_index (order_column)
- media_uuid_unique (uuid) — UNIQUE
- primary (id) — PRIMARY

Relaciones físicas:

- Sin FK salientes.

## Infraestructura Laravel

La tabla media corresponde a infraestructura de MediaLibrary y conserva sus nombres oficiales por excepción aprobada en CHG-0007. Su vínculo model_type/model_id es polimórfico y no una FK física a todas las entidades; los servicios validan el dueño. La tabla migrations mantiene el registro interno del framework. Su convención no representa una entidad clínica o contable. No hay tablas de sesión/caché/colas en la base: se usan archivos locales y ejecución sincrónica.

## Integridad adicional

Auditoría: triggers aud_no_update y aud_no_delete bloquean UPDATE/DELETE. comisiones_detalle usa columnas generadas para restringir únicamente comisiones normales. Las referencias genéricas de auditoría y notificaciones no son FK a todas las tablas: su consistencia requiere los servicios de dominio.

## CHG-0016 — consulta derivada sin migración
No cambian tablas, columnas, claves ni cardinalidades. Se reutilizan índice paciente/período de facturas y FK de cobro_imputaciones a factura. Los alias fac_alerta_posterior_id y fac_alerta_pagado_centavos pertenecen solo al resultado SELECT; no son columnas persistidas. Se compara dinero en centavos enteros derivados de DECIMAL(2), evitando residuos de SUM en SQLite. MySQL conserva aritmética decimal.


## CHG-0017 — tareas de recibos
Unicidad rec_cobro_factura_unique sobre (rec_cob_id,rec_fac_id) e índice rec_estado_limite_index sobre estado/plazo. No nuevas columnas ni FK. La generación de tareas usa exclusivamente nuevas imputaciones completas con requisito histórico explícito; no backfill.


## CHG-0018 — condiciones de entrega
Tres columnas nullable de obras_sociales: os_recibo_canal (portal/email), os_recibo_destino y os_recibo_instrucciones. No nuevas FK ni entidades. Copia conservada en cob_contexto de nuevas acreditaciones; antecedentes no modificados.

## CHG-0019 — originales de recibos
Sin cambios de esquema. media.model_type/model_id admite también ReciboCobro mediante validación de servicio y controlador. Datos de archivo se guardan en columnas oficiales de media y custom_properties (nombre_original, sha256, usuario_id, carga_id). Sigue siendo relación polimórfica, sin FK física a recibos_cobro.

## CHG-0020 — cartera derivada
Sin cambios de esquema, índices o cardinalidades; diccionario vigente. Consulta facturas exigibles y suma de cobro_imputaciones por fac_id para deuda en centavos; agregación de resultados BigInteger en aplicación. No tabla de saldos duplicada ni mutaciones desde el reporte. Paciente/cobertura/sede históricos en fac_contexto; contactos actuales desde obras_sociales.

## CHG-0021 — bandeja de recibos
Sin cambios de esquema/índices/FK; diccionario actual permanece vigente. Agregación por rec_estado y rec_fecha_limite usa atributos e índice de tarea existentes. Se cuenta cada tarea una vez y no se agregan tablas de contadores ni se escriben estados/auditorías al consultar. Instante de corte UTC a segundos, igual a timestamps persistidos.


## CHG-0025 — estados de presentación e informes
Migración incremental amplía presentaciones.pre_estado_portal con enviada/recibida y documentos_periodo.doc_tipo con informe. No cambia IDs, FK, índices ni cardinalidades. Reversión rechaza registros que usan valores nuevos; no convierte ni elimina historia. Metadatos regenerados desde principal tras aplicar migración y conservar conteos.


## CHG-0026 — historial de entrega
recibos_eventos agrega FK restrict a recibos_cobro y usuarios (ambas relaciones 1:N), UUID global único e índice de historia por recibo/fecha/ID. rce_no_update y rce_no_delete bloquean alteración o borrado de eventos en MySQL/SQLite. No nuevas columnas en recibos_cobro; estado y fecha de envío existentes actúan como resumen. Reversión impide eliminar tabla con eventos. Se mantienen prefijos de dominio y excepción media exclusiva.

## CHG-0027 — contexto de comisiones normales
Siete columnas nullable nuevas: liquidaciones_clinicas.liq_carga_id UUID único, liq_usu_id FK restrict a usuarios, liq_contexto JSON; comisiones_detalle.com_imp_id FK restrict a cobro_imputaciones, com_base_neta DECIMAL(12,2), com_porcentaje DECIMAL(5,2), com_contexto JSON. 22 tablas; unicidades normales existentes intactas. Sin completar valores anteriores. Rollback bloqueado si cualquiera de las columnas contiene contexto nuevo. Aplicación en principal verificada por igualdad de atributos anteriores/conteos, sin fixtures.

## CHG-0028 — reporte derivado
Sin cambios de tablas, índices, columnas ni claves. Lectura de cobros/imputaciones/FC, comisiones/rendiciones y recibos existentes; deduplicación de com_id en totales. Diccionario estructural de CHG-0027 continúa vigente.

## CHG-0029 — auditoría derivada por clínica
Sin cambios de tablas, índices, columnas ni claves. Lectura agrupada por `clinicas` de `liquidaciones_clinicas`/`comisiones_detalle` y `facturas`/`cobro_imputaciones`/`cobros_bancarios`. Diccionario estructural de CHG-0027 continúa vigente.

## CHG-0030 — balanza mensual derivada
Sin cambios de tablas, índices, columnas ni claves. Lectura agrupada por `fac_periodo` sobre `facturas` vigentes y `cobro_imputaciones`. Diccionario estructural de CHG-0027 continúa vigente.

## CHG-0034 — libro maestro Excel derivado
Sin cambios de tablas, índices, columnas ni claves. Lectura consolidada de `facturas`, `cobro_imputaciones`, `cobros_bancarios`, `liquidaciones_clinicas` y `comisiones_detalle`. Diccionario estructural de CHG-0027 continúa vigente.
