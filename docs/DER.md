# DER — relaciones físicas

Generado desde el esquema real. Incluye PK, FK y atributos clave; BASE_DE_DATOS.md detalla todas las columnas e índices. Una relación no implica un módulo implementado.

```mermaid
erDiagram
    usuarios {
        bigint usu_id PK
        varchar usu_nombre
    }
    configuraciones {
        bigint cfg_id PK
    }
    clinicas {
        bigint cli_id PK
        varchar cli_nombre
        decimal cli_porcentaje_comision
    }
    obras_sociales {
        bigint os_id PK
        varchar os_nombre
    }
    pacientes {
        bigint pac_id PK
        varchar pac_codigo
        varchar pac_dni
        bigint pac_cli_id FK
        bigint pac_os_id FK
        enum pac_estado
        text pac_nota_estado
    }
    clinicas ||--o{ pacientes : "pac_cli_id"
    obras_sociales ||--o{ pacientes : "pac_os_id"
    resoluciones_arancelarias {
        bigint res_id PK
        varchar res_codigo
    }
    facturas {
        bigint fac_id PK
        bigint fac_pac_id FK
        bigint fac_cli_id FK
        bigint fac_os_id FK
        bigint fac_res_id FK
        enum fac_tipo
        varchar fac_periodo
        decimal fac_importe_bruto
        enum fac_estado
        bigint fac_reemplazada_por_id FK
        bigint fac_aut_id FK
        bigint fac_doc_id FK
        bigint fac_nc_de_id FK
        bigint fac_usu_id FK
        bigint fac_reemplazo_usu_id FK
    }
    autorizaciones |o--o{ facturas : "fac_aut_id"
    clinicas ||--o{ facturas : "fac_cli_id"
    documentos_periodo |o--o{ facturas : "fac_doc_id"
    facturas |o--o{ facturas : "fac_nc_de_id"
    obras_sociales ||--o{ facturas : "fac_os_id"
    pacientes |o--o{ facturas : "fac_pac_id"
    facturas |o--o{ facturas : "fac_reemplazada_por_id"
    usuarios |o--o{ facturas : "fac_reemplazo_usu_id"
    resoluciones_arancelarias |o--o{ facturas : "fac_res_id"
    usuarios |o--o{ facturas : "fac_usu_id"
    presentaciones {
        bigint pre_id PK
        bigint pre_fac_id FK
    }
    facturas ||--o{ presentaciones : "pre_fac_id"
    cobros_bancarios {
        bigint cob_id PK
        bigint cob_os_id FK
        bigint cob_usu_id FK
    }
    obras_sociales ||--o{ cobros_bancarios : "cob_os_id"
    usuarios |o--o{ cobros_bancarios : "cob_usu_id"
    cobro_imputaciones {
        bigint imp_id PK
        bigint imp_cob_id FK
        bigint imp_fac_id FK
        bigint imp_usu_id FK
    }
    cobros_bancarios ||--o{ cobro_imputaciones : "imp_cob_id"
    facturas ||--o{ cobro_imputaciones : "imp_fac_id"
    usuarios |o--o{ cobro_imputaciones : "imp_usu_id"
    recibos_cobro {
        bigint rec_id PK
        bigint rec_fac_id FK
        bigint rec_cob_id FK
        enum rec_estado
    }
    cobros_bancarios ||--o{ recibos_cobro : "rec_cob_id"
    facturas ||--o{ recibos_cobro : "rec_fac_id"
    recibos_eventos {
        bigint rce_id PK
        bigint rce_rec_id FK
        bigint rce_usu_id FK
        enum rce_estado
    }
    recibos_cobro ||--o{ recibos_eventos : "rce_rec_id"
    usuarios ||--o{ recibos_eventos : "rce_usu_id"
    liquidaciones_clinicas {
        bigint liq_id PK
        bigint liq_cli_id FK
        bigint liq_usu_id FK
    }
    clinicas ||--o{ liquidaciones_clinicas : "liq_cli_id"
    usuarios |o--o{ liquidaciones_clinicas : "liq_usu_id"
    comisiones_detalle {
        bigint com_id PK
        bigint com_liq_id FK
        bigint com_fac_id FK
        bigint com_pac_id FK
        varchar com_periodo
        decimal com_monto_pagado
        enum com_tipo
        varchar com_normal_periodo
        bigint com_imp_id FK
    }
    facturas ||--o{ comisiones_detalle : "com_fac_id"
    cobro_imputaciones |o--o{ comisiones_detalle : "com_imp_id"
    liquidaciones_clinicas ||--o{ comisiones_detalle : "com_liq_id"
    pacientes |o--o{ comisiones_detalle : "com_pac_id"
    notificaciones_sistema {
        bigint not_id PK
        enum not_tipo
        varchar not_referencia_tipo
    }
    auditoria_logs {
        bigint aud_id PK
        bigint aud_usu_id FK
    }
    usuarios |o--o{ auditoria_logs : "aud_usu_id"
    ia_conversaciones {
        bigint iac_id PK
        bigint iac_usu_id FK
    }
    usuarios ||--o{ ia_conversaciones : "iac_usu_id"
    ia_mensajes {
        bigint iam_id PK
        bigint iam_iac_id FK
    }
    ia_conversaciones ||--o{ ia_mensajes : "iam_iac_id"
    autorizaciones {
        bigint aut_id PK
        bigint aut_pac_id FK
        bigint aut_os_id FK
        enum aut_estado
        bigint aut_validada_por_id FK
        bigint aut_renueva_id FK
    }
    obras_sociales ||--o{ autorizaciones : "aut_os_id"
    pacientes ||--o{ autorizaciones : "aut_pac_id"
    autorizaciones |o--o{ autorizaciones : "aut_renueva_id"
    usuarios |o--o{ autorizaciones : "aut_validada_por_id"
    documentos_periodo {
        bigint doc_id PK
        bigint doc_pac_id FK
        varchar doc_periodo
        enum doc_tipo
        bigint doc_aut_id FK
        bigint doc_usu_id FK
    }
    autorizaciones |o--o{ documentos_periodo : "doc_aut_id"
    pacientes ||--o{ documentos_periodo : "doc_pac_id"
    usuarios ||--o{ documentos_periodo : "doc_usu_id"
    horarios_paciente {
        bigint hor_id PK
        bigint hor_pac_id FK
        bigint hor_cli_id FK
        bigint hor_aut_id FK
        enum hor_estado
    }
    autorizaciones |o--o{ horarios_paciente : "hor_aut_id"
    clinicas ||--o{ horarios_paciente : "hor_cli_id"
    pacientes ||--o{ horarios_paciente : "hor_pac_id"
    agenda_eventos {
        bigint age_id PK
        bigint age_hor_id FK
        bigint age_pac_id FK
        bigint age_cli_id FK
        enum age_tipo
    }
    clinicas |o--o{ agenda_eventos : "age_cli_id"
    horarios_paciente |o--o{ agenda_eventos : "age_hor_id"
    pacientes |o--o{ agenda_eventos : "age_pac_id"
    media {
        bigint id PK
    }
```

Usuarios, pacientes y cobros con relaciones opcionales se representan con cardinalidad cero o uno donde la FK admite NULL. Las referencias genéricas de auditoría/notificaciones y model_type/model_id de media no se dibujan como FK físicas.
