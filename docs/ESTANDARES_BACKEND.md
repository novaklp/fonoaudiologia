# Estándares profesionales de Backend — Gestión Fono

Guía obligatoria para diseñar, implementar, auditar y mantener cualquier módulo, CRUD o servicio backend en Gestión Fono. Complementa `AGENTS.md`, `ARQUITECTURA.md` y `ESTRUCTURA_SISTEMA.md`.

---

## 1. Arquitectura en capas (Regla de oro)

Todo flujo de escritura sigue estrictamente esta cadena:

```text
Ruta (middleware auth + EnsureActive)
  └─▶ Componente Livewire (delgado: estado UI, #[Locked], normalización básica, delegación)
        └─▶ Policy / Gate (autorización en servidor por acción y recurso)
              └─▶ Servicio de dominio (validación estricta, mutex/locks, DB::transaction, auditoría atómica)
                    └─▶ Modelo Eloquent (relaciones, casts, scopes; sin lógica de negocio pesada)
```

### Responsabilidades por capa
- **Livewire (`app/Livewire/*`)**:
  - Solo maneja estado de interfaz (filtros, modales abiertos, paso de wizard, formularios, recarga de lista).
  - **Prohibido** ejecutar `Model::create/update/delete`, lógica contable o `DB::transaction` directamente en un componente Livewire.
  - Todo identificador de recurso, token de idempotencia, modo de operación o huella de versión en propiedades públicas **debe llevar `#[Locked]`** para impedir manipulación desde el cliente.
- **Servicios de dominio (`app/Services/*`)**:
  - Contienen **toda** validación de negocio, autorización explícita, cálculo exacto, adquisición de bloqueos, escritura de modelos y registro en `AuditService`.
  - Si se requiere validar/normalizar payloads complejos reutilizables, extraer un objeto/helper dedicado (ej.: `PatientData`, `InvoiceData`, `WeeklyScheduleRules`).
- **Controladores HTTP (`app/Http/Controllers/*`)**:
  - Reservados exclusivamente para descargas privadas de archivos (`*FileController`) y exportaciones documentales (`*PdfController`, `MasterWorkbookController`).
  - Nunca servir lógica de CRUD por controlador REST separado.
- **Modelos (`app/Models/*`)**:
  - Declaran `$table`, `$primaryKey`, constantes `CREATED_AT` / `UPDATED_AT` prefijadas, `$fillable`, `$casts`, relaciones Eloquent y scopes de consulta limpios.
  - Nunca confiar en nombres por defecto de Laravel (`id`, `created_at`, `updated_at`) salvo la excepción técnica aprobada de `PrivateMedia` (`media`, `CHG-0007`).

---

## 2. Convenciones de Base de Datos y Migraciones

1. **Prefijos obligatorios**: cada tabla de dominio utiliza un prefijo único en todas sus columnas, PK, FK y timestamps (ej.: `pac_id`, `pac_cli_id`, `pac_created_at`). Consultar `BASE_DE_DATOS.md`.
2. **Migraciones incrementales**: nunca editar ni reescribir migraciones ya aplicadas. Toda evolución de esquema crea una nueva migración `YYYY_MM_DD_NNNNNN_descripcion.php` compatible con **MySQL 8.4** y **SQLite** (usado en pruebas en memoria).
3. **Integridad física y no borrado**:
   - Usar FK reales con `ON DELETE RESTRICT` en registros clínicos y contables; nunca habilitar cascadas destructivas que borren historia.
   - Proteger tablas append-only (`auditoria_logs`, `recibos_eventos`) con triggers `BEFORE UPDATE` y `BEFORE DELETE` en ambos motores.
   - Preservar contexto histórico en columnas JSON snapshot (`fac_contexto`, `cob_contexto`, `doc_contexto`, `liq_contexto`, `com_contexto`) para que editar un catálogo o ficha nunca reescriba documentos pasados.
4. **Regeneración documental obligatoria**: tras cualquier migración aplicada a `gestion_fono`, ejecutar:
   ```powershell
   .runtime\php\php.exe tools\generate-context.php
   ```
   y verificar el diff en `docs/BASE_DE_DATOS.md`, `docs/DER.md` y `docs/DER.mmd`.

---

## 3. Dinero, porcentajes y aritmética exacta

- **Cero `float` / `double`**: jamás calcular importes, saldos, retenciones o porcentajes con números de punto flotante de PHP.
- **Tipos en BD**: importes en `DECIMAL(12,2)`, porcentajes en `DECIMAL(5,2)`.
- **Validación y cálculo**:
  - Utilizar `App\Services\ExactDecimal` para validar, canonizar (aceptando `.` o `,`, sin separadores de miles ambiguos) y formatear cadenas decimales.
  - Para comparaciones/multiplicaciones exactas usar `Brick\Math\BigDecimal` y para sumatorias acumuladas de reportes/lotes usar centavos exactos con `Brick\Math\BigInteger`.
- **Redondeos**: no aplicar redondeos automáticos ni prorrateos implícitos sin regla de negocio aprobada por el usuario y cubierta por pruebas explícitas.

---

## 4. Fechas y zonas horarias

- **Persistencia**: los timestamps de Laravel (`*_created_at`, `*_updated_at`, `cob_acreditado_at`, etc.) se guardan siempre en **UTC**.
- **Presentación y fechas civiles**: toda validación de fecha civil (baja de paciente, fecha de acreditación, período `YYYY-MM`, rangos de reportes) usa `config('consultorio.timezone')` (`America/Argentina/Buenos_Aires`).
- **Rangos de fecha en consultas**: para incluir todo el día `hasta` de forma idéntica en SQLite y MySQL, usar límite superior exclusivo al día siguiente (`< hasta + 1 día`).

---

## 5. Autorización, validación y seguridad en servidor

1. **Doble defensa**:
   - Ocultar botones en Blade con `@can` es solo UX; **toda acción de Livewire y servicio debe autorizar en servidor** mediante `Gate::authorize(...)` o `$this->authorize(...)`.
   - Verificar que el usuario esté activo (`EnsureActive` + chequeo `usu_activo` en Policies).
2. **Validación de relaciones y estados**:
   - No aceptar IDs enviados por el navegador sin verificar existencia, pertenencia al paciente/clínica/cobertura correspondiente y estado habilitado (ej.: no facturar a paciente `baja`, no desimputar si hay comisión o recibo activo, no vincular reemplazo sin NC total).
3. **Mensajes en español**: toda regla de validación nueva debe entregar mensajes claros en español (`lang/es/validation.php` o mensajes dedicados en el validador).
4. **Protección de exportaciones**:
   - PDF (Dompdf): recursos remotos, PHP y JS deshabilitados; escapar todo texto libre; cabeceras `Cache-Control: private, no-store` y `X-Content-Type-Options: nosniff`.
   - Excel (PhpSpreadsheet): escribir todo campo de texto libre con `DataType::TYPE_STRING` para neutralizar inyección de fórmulas (`=`, `+`, `-`, `@`).

---

## 6. Transacciones, concurrencia e idempotencia

1. **Transacción + auditoría atómica**:
   - Toda mutación de dominio corre dentro de `DB::transaction(function () { ... })` e invoca `AuditService::log(...)` en la **misma** transacción. Si algo falla, se revierte todo sin dejar auditoría falsa ni estados a medias.
   - Nunca registrar contraseñas ni hashes (`usu_password`) en auditoría.
2. **Serialización de operaciones críticas**:
   - Adquirir el mutex correspondiente antes de leer estados críticos (`AgendaLock` para agenda/autorizaciones/bajas, `facturas_reemplazo_mutex` para reemplazos, `cobros_mutex` para cobros/recibos/comisiones).
   - Al bloquear múltiples filas (`lockForUpdate()`), ordenar siempre por PK ascendente para evitar deadlocks.
3. **Control de concurrencia optimista e idempotencia**:
   - En formularios de edición o flujos complejos, validar la huella de versión (`version`) del registro contra el estado actual bloqueado para evitar sobrescrituras silenciosas.
   - En operaciones de alta contable o carga de archivos, usar token UUID único + verificación de actor y entrada canónica: un reintento idéntico devuelve el resultado sin duplicar; un reintento con datos distintos se rechaza.

---

## 7. Adjuntos privados (`MediaLibrary`)

- Todos los originales se almacenan en disco privado (`documents`) con carpeta UUID por carga (`PrivateDocumentPathGenerator`).
- Validar cada archivo antes de persistir:
  - `DocumentUploadValidator` para PDF/JPEG/PNG (módulos clínicos/contables).
  - `ReceiptUploadValidator` cuando se admite además DOCX (solo Recibos; bloquea macros, DTD/entidades y relaciones externas).
- **Compensación ante rollback**: nunca envolver copias de archivos en reintentos automáticos de transacción SQL; ante excepción, limpiar exclusivamente el directorio UUID recién creado.
- **Descarga segura**: los controladores `*FileController` validan sesión, Policy, pertenencia del archivo al propietario, colección, disco, MIME y hash **SHA-256** antes de responder con `private, no-store, nosniff`.

---

## 8. Estándar de calidad y verificación Backend

Antes de cerrar cualquier cambio backend:
1. Formato de código: `.runtime\php\php.exe vendor\bin\pint --test` (sobre los archivos modificados).
2. Suite SQLite en memoria: `.runtime\php\php.exe artisan test` (secuencial).
3. Suite MySQL real (`gestion_fono_validation`): `.runtime\php\php.exe vendor\bin\phpunit -c phpunit.mysql.xml` (obligatorio ante cambios de validaciones, relaciones, restricciones, migraciones o transacciones; ejecutar con servidor QA detenido).
4. Toda nueva regla de negocio debe incluir pruebas Feature que cubran:
   - Camino feliz y persistencia real.
   - Rechazos de validación y estados inválidos.
   - Autorización por rol (`admin` permitido vs `profesional` / inactivo rechazado con `403`).
   - Registro de auditoría atómica y preservación de contexto histórico.
   - Concurrencia cuando el flujo compita por saldos, turnos o unicidad.
