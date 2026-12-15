# Estructura general del sistema — Gestión Fono

Documento maestro de referencia estructural. Verificado directamente contra el código fuente y el esquema real de MySQL (`CHG-0044`, 15/12/2026).

---

## 1. Stack tecnológico y entorno aislado

| Capa | Tecnología / versión real | Notas operativas |
|---|---|---|
| Lenguaje | PHP 8.3 (portable en `.runtime/php/`) | `max_execution_time=120`, autoload optimizado. No altera XAMPP. |
| Framework Backend | Laravel 12 (`laravel/framework ^12.0`) | Monolito SSR + Livewire; sin API pública ni SPA separada. |
| Interactividad UI | Livewire 3.6.4 + Alpine.js (incluido en Livewire) | Sin segunda copia de Alpine ni JS de Bootstrap/Tabler. |
| Framework Visual | Tabler `@tabler/core` 1.7.5 (exacto) + Vite 6 | Local sin CDN ni Google Fonts; iconos Lucide SVG locales. |
| Base de datos | MySQL 8.4 LTS (portable `127.0.0.1:3308`) | Principal `gestion_fono`; pruebas destructivas `gestion_fono_validation` + SQLite `:memory:`. |
| Adjuntos privados | `spatie/laravel-medialibrary ^11.0` | Tabla técnica `media` (excepción CHG-0007), discos privados `documents` y `document_uploads`. |
| PDF y Excel | `barryvdh/laravel-dompdf ^3.0` · `maatwebsite/excel ^3.1` | Reportes PDF A4 horizontal y Libro Maestro `.xlsx` multi-hoja con fórmulas. |
| Lectura documental | `smalot/pdfparser ^2.15` + Gemini API opcional (`composer/ca-bundle`) | Verificación documental híbrida de solo lectura; confirmación humana obligatoria. |
| Calidad y pruebas | PHPUnit 11 + Laravel Pint | `258` pruebas / `2.368` aserciones en SQLite y MySQL real. |
| Operación local | `iniciar.ps1` / `detener.ps1` | Web local `127.0.0.1:8088`; MySQL `127.0.0.1:3308`. Sin Docker ni Sail. |

---

## 2. Mapa de directorios y responsabilidades

```text
c:\xampp\htdocs\fonoaudiologia\
├── app/
│   ├── Http/
│   │   ├── Controllers/        # 10 controladores: 5 de descarga privada de archivos + 5 exportadores PDF/XLSX
│   │   └── Middleware/         # EnsureActive (bloquea cuentas inactivas en HTTP y Livewire)
│   ├── Livewire/               # 18 componentes delgados de pantalla (estado UI, filtros, modales, delegación)
│   ├── Models/                 # 22 modelos Eloquent (21 entidades de dominio con prefijos + PrivateMedia)
│   ├── Policies/               # 8 policies de autorización por dominio y acción
│   ├── Providers/              # AppServiceProvider (registro de Policies, Gate 'administrar', Paginator BS5)
│   └── Services/               # 33 servicios de dominio, validadores, cálculo exacto, bloqueos y reportes
├── config/
│   └── consultorio.php         # Zona horaria civil (America/Argentina/Buenos_Aires) y vars locales
├── database/
│   ├── migrations/             # 16 migraciones incrementales versionadas (MySQL 8.4 + SQLite)
│   └── seeders/                # Solo catálogos iniciales confirmados (nunca datos personales reales)
├── docs/                       # Memoria técnica, arquitectura, BD, DER, estándares y registros CHG-XXXX
├── lang/                       # Traducciones en español (es, validación y paginación)
├── resources/
│   ├── css/app.css             # Import de Tabler 1.7.5 + tokens y componentes del consultorio
│   ├── icons/lucide/           # 17 iconos SVG locales revisados con licencia
│   ├── js/app.js               # Entrada Vite
│   └── views/
│       ├── components/         # 8 componentes Blade reutilizables + 2 layouts (app, guest)
│       ├── livewire/           # 21 vistas Livewire (pantallas + subformularios)
│       ├── dashboard.blade.php # Tablero operativo /inicio
│       ├── audit.blade.php     # Registro de auditoría /auditoria
│       └── pdf/                # Plantillas documentales A4 horizontal (Dompdf)
├── routes/
│   └── web.php                 # Todas las rutas autenticadas y de acceso (sin API pública)
├── tests/Feature/              # 26 suites de pruebas funcionales, integridad y concurrencia
├── tools/
│   └── generate-context.php    # Generador automático de BASE_DE_DATOS.md, DER.md y DER.mmd desde MySQL
├── AGENTS.md                   # Reglas permanentes obligatorias de trabajo
├── iniciar.ps1 / detener.ps1   # Arranque y detención aislada de PHP 8.3 (8088) y MySQL 8.4 (3308)
├── phpunit.xml                 # Configuración de pruebas SQLite en memoria
└── phpunit.mysql.xml           # Configuración de pruebas MySQL real (gestion_fono_validation)
```

---

## 3. Mapa maestro de módulos (Capa a capa)

| Módulo | Ruta(s) | Livewire / Controller | Service(s) | Policy / Gate | Modelo(s) | Vista(s) | Pruebas |
|---|---|---|---|---|---|---|---|
| **Acceso y Setup inicial** | `/ingresar`, `/configuracion-inicial`, `/salir` | `Login`, `Setup` | `AuditService` | `guest` / `auth` + `EnsureActive` | `Usuario`, `AuditoriaLog` | `login`, `setup` | `PhaseOneTest` |
| **Tablero Inicio** | `/inicio` | `Route::view` | `ReceiptQueueService`, `SaltoCronologicoService` | `auth` + `EnsureActive` | `Paciente`, `Factura`, `ReciboCobro` | `dashboard` | `PhaseOneTest`, `ReceiptQueueTest`, `ChronologicalGapTest` |
| **Pacientes** | `/pacientes` | `PatientDirectory` | `PatientService`, `PatientData`, `HistoryPresenter`, `AgendaLock` | `PatientPolicy` | `Paciente`, `Clinica`, `ObraSocial`, `HorarioPaciente` | `patient-directory` | `PatientTest` |
| **Autorizaciones** | `/pacientes/{id}/autorizaciones` | `PatientAuthorizations` | `AuthorizationService`, `DocumentExtractionService`, `DocumentService`, `AgendaLock`, `HistoryPresenter` | `AuthorizationPolicy` | `Autorizacion`, `Paciente`, `ObraSocial`, `DocumentoPeriodo` | `patient-authorizations` | `AuthorizationTest`, `DocumentVerificationTest` |
| **Agenda semanal y Horarios** | `/agenda`, `/pacientes/{id}/horarios` | `ScheduleDirectory` | `ScheduleService`, `WeeklyScheduleRules`, `AgendaLock`, `HistoryPresenter` | `SchedulePolicy` | `HorarioPaciente`, `Paciente`, `Clinica`, `Autorizacion` | `schedule-directory` | `ScheduleTest`, `WeeklyScheduleRulesTest` |
| **Documentos privados** | `/pacientes/{id}/documentos`, `/pacientes/{id}/documentos/{docId}/archivo` | `DocumentDirectory`, `DocumentFileController` | `DocumentService`, `DocumentUploadValidator` | `DocumentPolicy` | `DocumentoPeriodo`, `PrivateMedia` | `document-directory` | `DocumentTest`, `DocumentUploadValidatorTest` |
| **Facturas, NC, Presentaciones y Reemplazos** | `/facturas`, `/facturas/{id}/archivos/{mediaId}` | `InvoiceDirectory`, `InvoiceFileController` | `InvoiceService`, `InvoiceData`, `InvoiceAttachmentService`, `InvoiceReplacementService`, `DocumentExtractionService`, `DocumentService`, `ExactDecimal`, `SaltoCronologicoService` | `InvoicePolicy` | `Factura`, `Presentacion`, `DocumentoPeriodo`, `Autorizacion`, `PrivateMedia` | `invoice-directory` | `InvoiceTest`, `InvoiceReplacementTest`, `DocumentVerificationTest` |
| **Cobros bancarios e Imputaciones** | `/cobros`, `/cobros/{id}/archivos/{mediaId}` | `CollectionDirectory`, `CollectionFileController` | `CollectionService`, `CollectionAttachmentService`, `ReceiptTaskService`, `ReceiptDeadline`, `ExactDecimal` | `CollectionPolicy` | `CobroBancario`, `CobroImputacion`, `Factura`, `ReciboCobro`, `PrivateMedia` | `collection-directory` | `CollectionTest`, `ReceiptDeadlineTest`, `ReceiptTaskTest` |
| **Recibos de cobro** | `/recibos`, `/recibos/{id}/archivos/{mediaId}` | `ReceiptDirectory`, `ReceiptFileController` | `ReceiptQueueService`, `ReceiptTrackingService`, `ReceiptAttachmentService`, `ReceiptUploadValidator`, `ReceiptDeadline` | `ReceiptPolicy` | `ReciboCobro`, `ReciboEvento`, `PrivateMedia` | `receipt-directory`, `receipt-tracking-form` | `ReceiptQueueTest`, `ReceiptTrackingTest`, `ReceiptAttachmentTest`, `ReceiptDeliveryTest` |
| **Comisiones y Rendiciones** | `/comisiones`, `/comisiones/{id}/archivos/{mediaId}` | `CommissionDirectory`, `CommissionFileController` | `CommissionService`, `CommissionAttachmentService`, `ExactDecimal` | `CommissionPolicy` | `LiquidacionClinica`, `ComisionDetalle`, `Factura`, `CobroImputacion`, `PrivateMedia` | `commission-directory`, `commission-payment-form`, `commission-special-form` | `CommissionTest`, `CommissionAttachmentTest` |
| **Cartera pendiente (#4)** | `/cartera`, `/cartera/pdf` | `PortfolioDirectory`, `PortfolioPdfController` | `PortfolioService`, `SaltoCronologicoService`, `ExactDecimal` | `InvoicePolicy` | `Factura`, `CobroImputacion`, `ObraSocial` | `portfolio-directory`, `pdf/*` | `PortfolioTest` |
| **Alertas de cobro** | `/alertas` | `CollectionAlerts` | `SaltoCronologicoService` | `InvoicePolicy` | `Factura`, `CobroImputacion` | `collection-alerts` | `ChronologicalGapTest` |
| **Reporte de cobros (#2)** | `/reportes/cobros`, `/reportes/cobros/pdf` | `CollectionReport`, `CollectionReportPdfController` | `CollectionReportService`, `ExactDecimal` | `CollectionPolicy`, `InvoicePolicy`, `CommissionPolicy`, `ReceiptPolicy` | `CobroBancario`, `CobroImputacion`, `Factura`, `ComisionDetalle`, `ReciboCobro` | `collection-report`, `pdf/*` | `CollectionReportTest` |
| **Auditoría comisiones (#3)** | `/reportes/comisiones`, `/reportes/comisiones/pdf` | `CommissionReport`, `CommissionReportPdfController` | `CommissionReportService`, `CommissionService`, `ExactDecimal` | `CommissionPolicy`, `InvoicePolicy`, `CollectionPolicy` | `Clinica`, `LiquidacionClinica`, `ComisionDetalle`, `Factura`, `CobroImputacion` | `commission-report`, `pdf/*` | `CommissionReportTest` |
| **Balanza mensual (#5)** | `/reportes/balanza`, `/reportes/balanza/pdf` | `MonthlyBalanceReport`, `MonthlyBalancePdfController` | `MonthlyBalanceService`, `ExactDecimal` | `InvoicePolicy`, `CollectionPolicy` | `Factura`, `CobroImputacion` | `monthly-balance-report`, `pdf/*` | `MonthlyBalanceReportTest` |
| **Libro Maestro Excel (#1)** | `/reportes/libro-maestro`, `/reportes/libro-maestro/xlsx` | `MasterWorkbookReport`, `MasterWorkbookController` | `MasterWorkbookService`, `ExactDecimal` | `InvoicePolicy`, `CollectionPolicy`, `CommissionPolicy`, `ReceiptPolicy` | `Factura`, `CobroBancario`, `CobroImputacion`, `LiquidacionClinica`, `ComisionDetalle` | `master-workbook-report` | `MasterWorkbookTest` |
| **Catálogos** | `/gestion/{clinicas\|obras-sociales\|resoluciones\|usuarios}` | `Catalog` | `CatalogService`, `ExactDecimal` | Gate `administrar` | `Clinica`, `ObraSocial`, `ResolucionArancelaria`, `Usuario` | `catalog` | `PhaseOneTest`, `ReceiptDeliveryTest` |
| **Configuración** | `/configuracion` | `Settings` | `AuditService` | Gate `administrar` | `Configuracion` | `settings` | `PhaseOneTest` |
| **Auditoría** | `/auditoria` | Closure en `routes/web.php` | `AuditService` | Gate `administrar` | `AuditoriaLog` | `audit` | `PhaseOneTest`, `SchemaIntegrityTest` |

---

## 4. Matriz de permisos verificada (`AppServiceProvider` + `app/Policies/`)

Todas las rutas autenticadas exigen sesión activa + middleware `EnsureActive` (tambien persistente en Livewire). Ninguna política habilita borrado destructivo (`delete` devuelve `false` en todas las entidades clínicas y contables).

| Dominio / Policy | `admin` (activo) | `profesional` (activo) | Inactivo |
|---|---|---|---|
| `Gate::allows('administrar')` (Catálogos, Configuración, Auditoría) | Acceso total | Denegado (`403`) | Denegado |
| `PatientPolicy` (`Paciente`) | `viewAny`, `view`, `create`, `update` (`delete: false`) | `viewAny`, `view` (solo lectura) | Denegado |
| `AuthorizationPolicy` (`Autorizacion`) | `viewAny`, `view`, `create`, `update` (`delete: false`) | `viewAny`, `view` (solo lectura) | Denegado |
| `SchedulePolicy` (`HorarioPaciente`) | `viewAny`, `view`, `create`, `update` (`delete: false`) | `viewAny`, `view` (solo lectura) | Denegado |
| `DocumentPolicy` (`DocumentoPeriodo`) | `viewAny`, `view`, `create` (`update/delete: false`) | `viewAny`, `view` (consulta y descarga) | Denegado |
| `InvoicePolicy` (`Factura`) | `viewAny`, `view`, `create` (`update/delete: false`) | `viewAny`, `view` (consulta y descarga) | Denegado |
| `CollectionPolicy` (`CobroBancario`) | `viewAny`, `view`, `create` (`update/delete: false`) | `viewAny`, `view` (consulta y descarga) | Denegado |
| `ReceiptPolicy` (`ReciboCobro`) | `viewAny`, `view`, `track`, `attach` | `viewAny`, `view` (consulta y descarga) | Denegado |
| `CommissionPolicy` (`LiquidacionClinica`) | `viewAny`, `view`, `create`, `attach` (`update/delete: false`) | `viewAny`, `view` (consulta y descarga) | Denegado |
| Reportes (`Cartera`, `Alertas`, `Cobros`, `Comisiones`, `Balanza`, `Libro Maestro`) | Consulta + descarga PDF/XLSX | Consulta + descarga PDF/XLSX | Denegado |

---

## 5. Bloqueos de concurrencia y discos privados

### Mutex internos en `configuraciones`
No son parámetros de negocio y nunca se muestran en `/configuracion`. Serializan transacciones críticas incluso sobre tablas vacías:
1. **`agenda_mutex`** (`AgendaLock`): serializa altas/ediciones/cancelaciones en `ScheduleService`, cambios de vigencia en `AuthorizationService` y cancelación automática por baja en `PatientService`.
2. **`facturas_reemplazo_mutex`** (`InvoiceReplacementService`): serializa la validación del grafo acíclico y el enlace de reemplazos de facturas.
3. **`cobros_mutex`** (`CollectionService`, `CommissionService`, `ReceiptTaskService`): serializa imputaciones, desimputaciones, creación de tareas de recibo y liquidaciones/anticipos/ajustes de comisiones.

### Almacenamiento privado de originales
- Discos privados fuera de `public/`: `documents` (originales persistidos en carpetas UUID) y `document_uploads` (temporales de carga).
- Todo acceso a archivo pasa por un controlador dedicado (`DocumentFileController`, `InvoiceFileController`, `CollectionFileController`, `ReceiptFileController`, `CommissionFileController`) que verifica sesión, cuenta activa, Policy, pertenencia del recurso, colección/disco/MIME e integridad **SHA-256**, respondiendo siempre con `Cache-Control: private, no-store` y `X-Content-Type-Options: nosniff`.

---

## 6. Módulos y tablas reservados (no implementados todavía)
- `notificaciones_sistema`: tabla reservada para alertas persistidas futuras (las alertas actuales de saltos cronológicos y bandeja de recibos son proyecciones derivadas en tiempo real).
- `ia_conversaciones` / `ia_mensajes`: estructura reservada para asistente de IA futuro con confirmación humana.
- Respaldo/restauración automatizada y despliegue en Hostinger: pendientes de implementación y prueba.
- Retiro de precarga temporal `CHG-0033` en `/ingresar`: obligatorio antes de entrega final.
