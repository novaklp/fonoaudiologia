# Contexto actual — 18/12/2026

## Acceso temporal de desarrollo — CHG-0033 (Retirar al finalizar el sistema)

Por solicitud del usuario, `/ingresar` precarga temporalmente un usuario y contraseña locales de desarrollo (`dev.admin@fonoaudiologia.local`, variables `DEV_LOGIN_EMAIL` y `DEV_LOGIN_PASSWORD` exclusivamente en `.env` fuera de Git) únicamente cuando `app()->isLocal() && ! app()->runningUnitTests()`. Sin contraseñas en Git ni documentación; la cuenta principal no fue alterada. Ver `cambios/CHG-0033.md`. **Recordatorio obligatorio: retirar esta precarga y desactivar el usuario temporal al finalizar el sistema.**

## Última entrega funcional — CHG-0053
Auditoría CRUD **Comisiones** (`CommissionService`, `CommissionDirectory`, `commission-directory.blade.php`, `commission-payment-form.blade.php`, `app.css`):
- **Resumen de pendientes por clínica (`pendingSummaryByClinic`)**: muestra arriba del historial de rendiciones pagadas las clínicas con períodos cobrados pendientes de rendir (cantidad de períodos, transferencias asociadas, bruto cobrado, comisión estimada exacta, badge `Pendiente` y botón **Rendir esta clínica**).
- **Selección por transferencia cobrada y precarga exacta**: dentro del modal de rendición permite filtrar por transferencia/OP cobrada (`pendingBankId`) o buscar por paciente/período/OP (`pendingSearch`), y al seleccionar un período cobrado (`addInvoice`) precarga automáticamente la base cobrada (`min(bruto, neto_bancario)`) y la comisión sugerida exacta (`BigDecimal`, `HALF_UP`, siempre editable antes de revisar y confirmar).
- **Consistencia UX/UI**: cinta del ciclo comercial marcada en `5. Comisión`, badges de estado (`Pagada` / `Pendiente` / `Anticipo` / `Ajuste`), `✓` en alerta, `type="button"`, `Limpiar filtros` en estado vacío y filtro mensual `whereBetween`.

Verificación final: Pint (`passed`), `npm run build` (`85` módulos, `3,27 s`), `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **278 pruebas / 2.567 aserciones (`62,45 s`)** y MySQL real `gestion_fono_validation` **278 / 2.567 (`00:59,614`)**. Sin cambios de esquema (`23` tablas). Ver `cambios/CHG-0053.md`.

## Entrega funcional anterior — CHG-0052
Blindaje de seguridad, control de cuota y caché `SHA-256` para todas las llamadas a Gemini API (`Cobros` y `Autorizaciones`):
- **`app/Services/GeminiGuardService.php`**: centraliza `RateLimiter` interno por usuario (`GEMINI_PER_MINUTE_LIMIT=10`, protegiendo también Livewire `/livewire/update`), tope diario global compartido (`GEMINI_DAILY_LIMIT=50`, con `0` como kill switch inmediato) y caché por huella `SHA-256` + modelo + tipo de extracción (`GEMINI_CACHE_MINUTES=15`) para no consumir cuota si se reanaliza el mismo comprobante.
- **Integración y unificación**: aplicado en `CobroExtractorService` y `DocumentExtractionService`, con modelo default `gemini-3-flash-preview`, `maxOutputTokens: 4096`, `throttle:15,1` en `POST /cobros/analizar` y configuración documentada en `config/services.php` y `.env.example`.

Verificación final: Pint (`passed`), SQLite **277 pruebas / 2.549 aserciones (`71,31 s`)** y MySQL real `gestion_fono_validation` **277 / 2.549 (`01:20,236`)**. Sin cambios de esquema (`23` tablas). Ver `cambios/CHG-0052.md`.

### Recordatorio obligatorio de seguridad antes de subir a producción (Hostinger)
Al momento de desplegar el proyecto en servidor público, **notificar al usuario y verificar obligatoriamente**:
1. `APP_ENV=production` y `APP_DEBUG=false` en `.env`.
2. Retirar precarga temporal de login (`CHG-0033`) y desactivar usuario temporal de desarrollo.
3. Forzar `HTTPS`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` y confirmar que `.env`, `storage/` y `vendor/` no sean accesibles públicamente (DocumentRoot apuntando exclusivamente a `public/`).
4. Verificar que la API key de Gemini siga en **Nivel gratuito** (o con Budget Alerts + Quota Caps + restricción exclusiva a *Generative Language API* en Google Cloud) y que las contraseñas de BD y cuentas admin sean robustas y únicas.
5. Activar respaldos periódicos de MySQL y `storage/app/private` fuera del acceso público.

## Entrega funcional anterior — CHG-0051
Refactorización de `/cobros` a flujo guiado en 1 paso con arquitectura estricta en 2 capas (IA + cruce determinístico) y separación de obras sociales (`ANDAR (OSVVRA)`, `OSPATCA`, `UPCN` en `gestion_fono`):
- **Capa A — `app/Services/CobroExtractorService.php`**: recibe capturas bancarias o PDFs de Orden de Pago (`jpg`, `jpeg`, `png`, `webp`, `pdf`, máx. 10 MiB), consulta Gemini REST API (`config('services.gemini')`, default `gemini-2.5-flash`, `response_mime_type: application/json`, TLS `CaBundle`) y sanitiza todos los importes a cadenas decimales exactas (`ExactDecimal`, nunca `float`), con fallback amigable ante falta de clave, error HTTP o JSON inválido.
- **Capa B — `app/Services/CobroMatcherService.php`**: cruce determinístico en PHP/MySQL (`exacto`, `suma_exacta`, `parcial`, `sin_coincidencia`) por N° de factura normalizado, CUIT/alias flexible de `ObraSocial`, pista de apellido de paciente en referencia bancaria e importe exacto en centavos (`± $1,00`), incluyendo pago conjunto (`subset sum` acotado de 2 a 6 facturas).
- **Interfaz y guardado atómico (`CobroAnalyzeController`, `POST /cobros/analizar`, `CollectionDirectory`, `collection-directory.blade.php`, `app.css`)**: zona drag-and-drop arriba del modal de alta con precarga automática sin auto-guardado, tabla de facturas pendientes de la OS con sugerencias pre-tildadas, badges explicativos, resumen en tiempo real (`Total seleccionado` vs. `Bruto` vs. `Diferencia`) y guardado atómico en una sola `DB::transaction` reutilizando `CollectionService::register()`, `CollectionService::allocate()` y `CollectionAttachmentService::attach()` (manteniendo intacto el flujo manual y la distribución posterior).

Verificación final: Pint (`passed`), `npm run build` (`85` módulos, `2,68 s`) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **274 pruebas / 2.532 aserciones (`55,95 s`)** y MySQL real `gestion_fono_validation` **274 / 2.532 (`01:33,706`)**. Sin migraciones nuevas (`23` tablas). Ver `cambios/CHG-0051.md`.

Pendientes vigentes: prueba visual y operativa en `http://127.0.0.1:8088/cobros` con captura bancaria y PDF de OP reales; cargar CUIT de `UPCN` y `Galeno` cuando estén confirmados; continuar auditoría CRUD de **Comisiones**; retirar precarga temporal `CHG-0033` antes de entrega final; completar los 8 DNI faltantes y sede de *Romero Cortez Gael Milan*; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0050
Auditoría CRUD **Recibos** y soporte de canal **Presencial / correo postal**:
- **Migración incremental `2026_12_18_000001_add_postal_channel_to_receipts`**: amplía `obras_sociales.os_recibo_canal` y `recibos_eventos.rce_canal` con `'presencial_postal'`, preservando los triggers inmutables `rce_no_update` / `rce_no_delete` en SQLite y MySQL.
- **Catálogo, seguimiento y vistas (`config/catalogs.php`, `CatalogService`, `ReceiptTrackingService`, `HistoryPresenter`, `receipt-directory.blade.php`, `receipt-tracking-form.blade.php`, `receipt-delivery.blade.php`, `receipt-events.blade.php`)**: permite configurar y registrar entregas presenciales/postales con dirección física en destino, suma badges con color por estado (`amber`/`blue`/`green`), `Limpiar filtros` en estado vacío, `type="button"`, `✓` en alerta y cinta de flujo (`4. Cobro y recibo`).

Verificación final: migración aplicada en `gestion_fono` (`67,63 ms`), `tools/generate-context.php` (`23` tablas), Pint y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **269 pruebas / 2.481 aserciones (`43,55 s`)** y MySQL real `gestion_fono_validation` **269 / 2.481 (`01:07,585`)**. Ver `cambios/CHG-0050.md`.

Pendientes vigentes: confirmar si se renombra `ANDAR / OSPATCA (OSVVRA)` a `ANDAR (OSVVRA)` en `obras_sociales`; continuar auditoría CRUD de **Comisiones**; recorrido visual en navegador (`CHG-0048`..`CHG-0050`); lectura opcional con `GEMINI_API_KEY`; retirar precarga temporal `CHG-0033` antes de entrega final; completar los 8 DNI faltantes y sede de *Romero Cortez Gael Milan*; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0049

Auditoría CRUD **Cobros** (`CollectionService`, `CollectionDirectory`, `collection-directory.blade.php`):

- **Cálculo exacto de neto y campos bancarios claros**: precarga `Retenciones = 0.00`, recalcula `Neto = Bruto - Retenciones` en UI con `ExactDecimal` (en centavos, manteniendo la validación estricta en servidor), distingue _Referencia bancaria / OP del extracto_ vs. _N° de OP oficial / lote_, y agrega campo opcional _Emisor en extracto bancario_ guardado en `cob_contexto['emisor_extracto']`.
- **Consulta y consistencia CRUD**: filtro mensual por `whereBetween` del mes completo, cinta de ciclo comercial (`4. Cobro`), `✓` en alerta de éxito, `type="button"` en botones no-submit y `.empty-state` diferenciado (`Limpiar filtros` / `Registrar cobro`).

Verificación final: Pint (`passed`), `npm run build` (`85` módulos) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **268 pruebas / 2.476 aserciones (`42,17 s`)** y MySQL real `gestion_fono_validation` **268 / 2.476 (`00:54,967`)**. Sin cambios de esquema (`23` tablas). Ver `cambios/CHG-0049.md`.

Pendientes vigentes: continuar auditoría CRUD por CRUD (Recibos / Comisiones); recorrido visual en navegador de `CHG-0048`/`CHG-0049`; lectura opcional con `GEMINI_API_KEY`; retirar precarga temporal `CHG-0033` antes de entrega final; completar los 8 DNI faltantes y sede de _Romero Cortez Gael Milan_; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0048

Rediseño Visual Global fusionando **Opción 3 (Salvia & Marfil)** en Modo Claro y **Opción 2 (Obsidian SaaS)** en Modo Oscuro, con tipografía local moderna y acciones de tabla rediseñadas:

- **Tipografía local (`@fontsource/outfit` + `@fontsource/dm-sans`, sin CDNs)**: `Outfit` en encabezados/marca/métricas y `DM Sans` con `tabular-nums` en tablas y formularios.
- **Modo Claro / Oscuro sin FOUC (`theme-toggle.js`, `app.blade.php`, `guest.blade.php`, `app.css`)**: `<meta name="color-scheme" content="light dark">` + micro-script inline inmediato + variables `light-dark(...)` cubriendo todo el sistema (sidebar, topbar, tarjetas, tablas, modales, formularios, login y FullCalendar) y botón visible en la topbar y menú móvil.
- **Modernización de tablas y vista Pacientes (`patient-directory.blade.php`, `app.css`, íconos Lucide `sun`/`moon`/`ellipsis`)**: barra de flujo del ciclo comercial, avatares circulares con iniciales, pills de sede, botones compactos con ícono (`Autorizaciones`, `Facturas`) + menú desplegable `⋯` accesible (`Documentos`, `Horarios`, `Ver ficha`, `Editar`), y `.row-actions` estilizados como botones en el resto de los módulos.

Verificación final: `npm run build` (`85` módulos, `3,24 s`) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **267 pruebas / 2.466 aserciones (`97,89 s`)** y MySQL real `gestion_fono_validation` **267 / 2.466 (`00:54,358`)**. Sin cambios de esquema (`23` tablas). Ver `cambios/CHG-0048.md`.

Pendientes vigentes: recorrido visual en `http://127.0.0.1:8088/pacientes` y `/agenda` (Claro y Oscuro); continuar auditoría CRUD por CRUD (Cobros / Recibos / Comisiones); lectura opcional de autorizaciones/cronogramas con `GEMINI_API_KEY`; retirar precarga temporal `CHG-0033` antes de entrega final; completar los 8 DNI faltantes y sede de _Romero Cortez Gael Milan_; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0047

Rediseño UX/UI profesional de **Agenda** con cronograma horario interactivo (**FullCalendar 6** compilado localmente en Vite, sin CDNs) + **Modern Web Guidance**:

- **Cronograma interactivo (`resources/js/agenda-calendar.js`, `schedule-directory.blade.php`, `app.css`)**: grilla horaria `07:30–21:00` por tramos de 15 min con bloques proporcionales, línea roja de hora actual (`nowIndicator`), vistas **Día / Semana / Mes / Lista**, cambio automático a `listWeek` en móvil (`< 768px`), `@container agenda-shell`, targets `>= 44px` en pantallas táctiles, `role="toolbar"` accesible y feedback en clipboard para **Copiar WhatsApp**.
- **Feed JSON y acciones rápidas en 1 clic (`AgendaFeedController`, `/agenda/eventos`, `AgendaEventService::calendarEvents`, `ScheduleDirectory`)**:
    - Clic en cualquier turno abre panel rápido (_✓ Asistencia confirmada_, _✕ No asiste hoy_, _Nota / editar novedad_, _Editar franja_, _Ver historial_).
    - Clic en cualquier hueco vacío del cronograma permite elegir en 1 clic _Franja semanal recurrente_, _Turno puntual_ o _Descanso_ con esa fecha y hora precargadas.

Verificación final: Pint (`passed`), `npm run build` (`77` módulos, `11,67 s`) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **267 pruebas / 2.466 aserciones (`89,18 s`)** y MySQL real `gestion_fono_validation` **267 / 2.466 (`02:06,525`)**. Sin cambios de esquema (`23` tablas). Ver `cambios/CHG-0047.md`.

Pendientes vigentes: recorrido visual en `http://127.0.0.1:8088/agenda`; continuar auditoría CRUD por CRUD (Cobros / Recibos / Comisiones); rediseño global de tipografía y estética moderna en el resto de módulos tras cerrar validaciones; lectura opcional de cronogramas por imagen (requiere `GEMINI_API_KEY`); retirar precarga temporal `CHG-0033` antes de entrega final; completar los 8 DNI faltantes y sede de _Romero Cortez Gael Milan_; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0046

Auditoría CRUD **Agenda / Horarios** y agenda operativa profesional (Diaria / Semanal / Mensual, novedades puntuales, PDF/WhatsApp) más horario descriptivo en **Autorizaciones**:

- **Bloqueos y precarga en franjas (`ScheduleService`, `ScheduleDirectory`, `schedule-directory.blade.php`)**: bloqueado crear o reactivar franjas activas para pacientes en `baja`; alta desde `/agenda` lista solo pacientes activos y precarga su sede (`pac_cli_id`); selector de autorización muestra únicamente autorizaciones validadas; corregida autorización de `useAuthorizationDates()` al editar y `type="button"` en botones no-submit.
- **Vistas Diaria / Semanal / Mensual, paleta profesional y novedades puntuales (`2026_12_17_000001_create_agenda_events_table`, `AgendaEvento`, `AgendaEventService`)**: tabla `agenda_eventos` (FK restrict a `horarios_paciente`, `pacientes`, `clinicas`) para `asistencia_confirmada`, `no_asiste` (libera el hueco solo ese día para un `turno_puntual`), `turno_puntual` (con bloqueo estricto de superposición), `descanso` y `nota`. Estados visuales en `app.css`: _OS autorizada_, _Esperando autorización_, _Asistencia confirmada_, _No asiste_, _Turno puntual_ y _Descanso_. Estas marcas son exclusivamente operativas/visuales y nunca alteran facturación ni planillas.
- **Exportación PDF y WhatsApp (`AgendaPdfController`, `/agenda/pdf`, `pdf/agenda.blade.php`)**: descarga PDF A4 diario/semanal autorizada para admin y profesional (`private, no-store, nosniff`) y botón `Copiar WhatsApp` en la cabecera.
- **Autorizaciones (`AuthorizationService`, `PatientAuthorizations`, `patient-authorizations.blade.php`)**: campo opcional `Días y horarios declarados en la autorización` guardado en `aut_datos_cargados`/`aut_datos_confirmados` con **aviso descriptivo no bloqueante** si coincide con otra autorización activa.

Verificación final: migración aplicada en `gestion_fono`, `tools/generate-context.php` (`23` tablas en `BASE_DE_DATOS.md`/`DER.md`), Pint (`passed`), `npm run build` (`61` módulos) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **266 pruebas / 2.442 aserciones (`62,95 s`)** y MySQL real `gestion_fono_validation` **266 / 2.442 (`43,912 s`)**. Límite real: verificación visual en navegador pendiente para `CHG-0045`/`CHG-0046`. Ver `cambios/CHG-0046.md`.

Pendientes vigentes: continuar auditoría CRUD por CRUD (Cobros / Recibos / Comisiones); rediseño global de tipografía y estética moderna tras cerrar validaciones; lectura opcional de cronogramas por imagen (requiere `GEMINI_API_KEY`); retirar precarga temporal `CHG-0033` antes de entrega final; completar los 8 DNI faltantes y sede de _Romero Cortez Gael Milan_; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0045

Auditoría CRUD **Catálogos** (Clínicas y sedes, Resoluciones arancelarias, Usuarios y accesos) y alineación visual/estructural de `catalog.blade.php` con `ESTANDARES_FRONTEND_Y_CRUD.md`:

- **Clínicas y sedes (`Catalog`, `CatalogService`)**: si se marca `Consultorio propio` (`cli_es_propio`), la UI ajusta automáticamente `porcentaje_comision = '0.00'` y el servidor bloquea cualquier comisión `> 0` (`BigDecimal`). Unicidad case-insensitive + `trim()` en nombres.
- **Resoluciones arancelarias (`ResolucionArancelaria`, `Catalog`, `CatalogService`)**: relación `facturas()`, precarga de año/mes actuales en `create()`, orden cronológico (`res_anio DESC, res_mes DESC, res_id DESC`), unicidad case-insensitive de código+período, y aviso `.notice.info` al editar una resolución ya referenciada por facturas aclarando que el histórico no se recalcula.
- **Usuarios y consistencia CRUD (`Catalog`, `catalog.blade.php`)**: búsqueda por nombre o correo (`usu_email`), etiquetas legibles para campos `select` en la tabla (`Administrador`/`Profesional`, canales), rótulo contextual de contraseña al crear (`mínimo 12 caracteres`), `wire:key` en filas, `type="button"` en cierre de modal, `wire:target="save"` y botón `Limpiar filtros` en estado vacío.

Verificación final: Pint, `npm run build` (`61` módulos) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **261 pruebas / 2.398 aserciones (`01:40,246`)** y MySQL real `gestion_fono_validation` **261 / 2.398 (`01:57,451`)**. Límite real: el recorrido automatizado en Chrome (`8090`) quedó bloqueado porque Chrome no tenía depuración remota activa (`DevToolsActivePort` ausente); QA `8090` detenido. Sin cambios de esquema ni migraciones. Ver `cambios/CHG-0045.md`.

Pendientes vigentes: recorrido visual en navegador de `CHG-0045` (al habilitar Chrome o revisar en `8088`); continuar auditoría CRUD por CRUD (Agenda / Cobros / Recibos / Comisiones); rediseño global de tipografía y estética moderna tras cerrar validaciones; retirar precarga temporal `CHG-0033` antes de entrega final; definir las 3 sedes vacías iniciales (`Senderos`, `CITBE`, `Meraki`) y completar DNI pendientes; y respaldo/restauración + preparación de despliegue en Hostinger.

## Última entrega documental — CHG-0044

Consolidación integral de documentación estructural y estándares profesionales del sistema (sin cambios de código ejecutable ni esquema):

- **Verificación en vivo de esquema**: ejecutado `tools/generate-context.php` contra MySQL 8.4.13 (`22` tablas documentadas en `BASE_DE_DATOS.md`, `DER.md` y `DER.mmd`, sin drift).
- **Nuevos documentos maestros**:
    - `docs/ESTRUCTURA_SISTEMA.md`: stack, árbol de directorios, mapa completo módulo por módulo (rutas → Livewire/Controller → Services → Policies → Models → Vistas → Tests), matriz de permisos verificada en `app/Policies/`, mutex internos y discos privados.
    - `docs/ESTANDARES_BACKEND.md`: reglas profesionales de arquitectura en capas, prefijos y migraciones incrementales, dinero exacto (`ExactDecimal`/`BigDecimal`/`BigInteger`), fechas UTC/Buenos Aires, `#[Locked]`, transacciones + auditoría atómica, adjuntos privados y pruebas SQLite/MySQL.
    - `docs/ESTANDARES_FRONTEND_Y_CRUD.md`: Design System real (Tabler 1.7.5 + tokens CSS + Lucide), anatomía obligatoria de vistas CRUD, tablas/tarjetas móviles (`data-label`), modales (`app-backdrop`/`app-dialog`), patrones avanzados (`.verification-card`, `.wizard-steps`, `.invoice-choice`) y checklist de consistencia por CRUD.
- **Actualización de documentos existentes**: consolidados `ARQUITECTURA.md` (eliminadas referencias obsoletas a Breeze y módulos ya entregados), `ENTIDADES.md` (estados y relaciones polimórficas consolidadas), `DISENO_INTERFAZ.md` (`CHG-0037` a `CHG-0044`), `INDICE.md` y `HISTORIAL_CAMBIOS.md`. Ver `cambios/CHG-0044.md`.

## Última entrega funcional — CHG-0043

Auditoría CRUD **Obras Sociales** (metodología, requisitos documentales, CUIT/nomenclador) y control de autorización con acceso rápido en **Facturación**:

- **Migración incremental `2026_12_15_000001_extend_coverage_presentation_and_requirements`**: amplía `obras_sociales.os_presentacion_canal` y `presentaciones.pre_canal` a `portal`, `email`, `whatsapp`, `otro`; agrega `os_presentacion_destino_otro`, `os_req_planilla` (default `true`), `os_req_autorizacion`, `os_req_informe` y `os_req_informe_meses`. Aplicada en `gestion_fono` y reflejada en `BASE_DE_DATOS.md`.
- **Validaciones en Obras Sociales (`Catalog`, `CatalogService`, `catalogs.php`)**: normaliza CUIT con o sin guiones a 11 dígitos impidiendo duplicados, exige `os_porcentaje_facturacion > 0` hasta `100` y mantiene opcional el destino de presentación.
- **Integración en Facturación (`InvoiceDirectory`, `InvoiceService`, `invoice-directory.blade.php`)**:
    - Bloquea avance en Etapa 1 si el paciente ambulatorio no tiene autorización en su ficha y ofrece acceso rápido inline (`+ Cargar autorización ahora`) dentro del mismo modal para crearla y continuar sin salir de `/facturas`.
    - Etapa 2 adapta la obligatoriedad de planilla (`os_req_planilla`) y muestra requisitos de autorización/informe periódico; Etapa 3 y Seguimiento heredan cualquiera de los 4 canales.

Verificación final: Pint y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **258 pruebas / 2.368 aserciones (`115,04 s`)** y MySQL real `gestion_fono_validation` **258 / 2.368 (`02:04,283`)**. QA aislado en `8090`: Obras Sociales (CUIT con guiones/duplicado, nomenclador > 0, WhatsApp y requisitos) + Facturas (alerta sin autorización + carga rápida inline + Etapa 2 opcional según OS + Etapa 3 heredando WhatsApp + persistencia tras recarga) y `1440/390/320` con `0` desbordes y `0` errores JS. QA detenido; principal `8088` y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0043.md`.

Pendientes vigentes: continuar auditoría CRUD por CRUD (Clínicas / Resoluciones / Usuarios / Agenda / Cobros / Recibos / Comisiones); rediseño global de tipografía y estética moderna tras cerrar validaciones; retirar precarga temporal `CHG-0033` antes de entrega final; definir las 3 sedes vacías iniciales (`Senderos`, `CITBE`, `Meraki`) y completar DNI pendientes; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0042

Auditoría y blindaje de validaciones en CRUD **Pacientes** (`PatientData`, `PatientService`, `PatientDirectory`):

- **Longitud válida de DNI (7 a 9 dígitos)**: exige entre 7 y 9 dígitos numéricos tras normalizar puntos/espacios/guiones.
- **Sesiones autorizadas `min:1`**: rechaza `0` o negativos con mensaje claro en español cuando se informa el campo (mantiene número de afiliado opcional).
- **Cancelación automática de agenda al dar de baja**: al pasar un paciente a `baja`, `PatientService::save()` adquiere `AgendaLock`, cancela automáticamente todos sus `HorarioPaciente` activos conservando el motivo y audita cada cancelación en `auditoria_logs`, mostrando aviso previo en el modal y conteo en el mensaje de guardado.

Verificación final: Pint y `view:cache`/`view:clear` aprobados. Suites secuenciales completas tras el ajuste de mensaje `sessions.min`: SQLite **257 pruebas / 2.332 aserciones (`57,65 s`)** y MySQL real `gestion_fono_validation` **257 / 2.332 (`01:47,881`)**. QA aislado en `8090`: DNI corto/largo, `sessions = 0`, alta válida, aviso y cancelación automática de horario en `/pacientes/1/horarios`, `1440/390/320` con `0` desbordes y `0` errores JS. QA detenido; principal `8088` y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0042.md`.

Pendientes vigentes: continuar auditoría CRUD por CRUD (Cobros / Recibos / Comisiones / Agenda / Catálogos); rediseño global de tipografía y estética moderna tras cerrar validaciones; retirar precarga temporal `CHG-0033` antes de entrega final; definir las 3 sedes vacías iniciales (`Senderos`, `CITBE`, `Meraki`) y completar DNI pendientes; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0041

Validación estricta por etapas en el wizard de **Facturación**, bloqueo ante paciente inexistente o inactivo y obligatoriedad de planilla/informe:

- **Stepper validado en servidor (`InvoiceDirectory`)**: `maxValidatedStep` controla el avance real (`validateStepOne()` y `validateStepTwo()`). Ninguna etapa muestra `✓` ni se destraba al hacer clic sin aprobar la validación previa en servidor, y `save()` vuelve a validar ambas etapas.
- **Detección y bloqueo de paciente inexistente o inactivo (`baja`)**: `DocumentExtractionService` clasifica `matched.patient_status` (`active`, `inactive`, `not_found`, `unknown`); ante `not_found` o `inactive` la tarjeta `.verification-card.is-error` muestra alerta explícita con enlace a `/pacientes` y bloquea el avance y el guardado. `InvoiceService::register()` exige `pac_estado === 'activo'` y el selector del formulario lista solo pacientes activos.
- **Obligatoriedad en Etapa 2**: en facturas ambulatorias se exige adjuntar la **planilla de asistencia** para avanzar a Etapa 3 o guardar; si se marca que el período requiere **informe de tratamiento**, se exige adjuntar el archivo del informe.

Verificación final: Pint, `npm run build` (`61` módulos) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **256 pruebas / 2.311 aserciones (`60,18 s`)** y MySQL real `gestion_fono_validation` **256 / 2.311 (`01:21,063`)**. QA aislado en `8090`: stepper bloqueado en vacío, bloqueo por paciente no registrado y paciente `baja`, bloqueo en Etapa 2 sin planilla e informe, alta completa `FC 00002-00000901` persistida tras recargar y `0` desbordes en `1440/390/320` con `0` errores JS. QA detenido; principal `8088` reiniciado y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0041.md`.

Pendientes vigentes: auditar junto al usuario las validaciones y reglas de cada CRUD uno por uno (consultando dudas de negocio antes de cambiar código); rediseño global de tipografía y estética moderna tras cerrar validaciones; retirar precarga temporal `CHG-0033` antes de entrega final; definir las 3 sedes vacías iniciales (`Senderos`, `CITBE`, `Meraki`) y completar DNI pendientes; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0040

Wizard de 3 pasos en **Facturación** (Factura C → Planilla e Informe → Resumen y presentación), metodología heredada desde **Obras Sociales** y reemplazo de factura restringido solo tras Nota de Crédito total:

- **Metodología de presentación en Obras Sociales**: migración incremental `2026_12_14_000001_add_presentation_channel_to_coverages` (`obras_sociales.os_presentacion_canal`), configurable en `/gestion/obras-sociales` y heredada automáticamente en el Paso 3 de Factura C y en el modal de Seguimiento (`present()`), conservando intacto el historial ya registrado cuando se modifica a futuro.
- **Wizard por etapas en `Registrar Factura C`**: Etapa 1 (Factura C + verificación documental), Etapa 2 (Planilla de asistencia + selector/adjunto de Informe de tratamiento semestral guardado en `documentos_periodo` tipo `informe`) y Etapa 3 (resumen del paquete, metodología de la obra social y opción de registrar la presentación inicial en el mismo guardado).
- **Reemplazo solo tras NC total**: ocultado `Vincular factura de reemplazo` en facturas activas (solo aparece cuando `fac_estado === 'anulada_nc'`) y exigida la NC total en `InvoiceReplacementService::link()`.

Verificación final: migración en `gestion_fono` (`54,08 ms`) + `tools/generate-context.php` (`22` tablas), Pint, `npm run build` (`61` módulos) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **255 pruebas / 2.278 aserciones (`32,71 s`)** y MySQL real `gestion_fono_validation` **255 / 2.278 (`01:01,273`)**. QA aislado en `8090`: CRUD Obras sociales, wizard 3 pasos completo con planilla + informe + presentación heredada, botón de reemplazo oculto en factura activa, persistencia tras recarga y `0` desbordes en `1440/390/320` con `0` errores JS. QA detenido; principal `8088` reiniciado y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0040.md`.

Pendientes vigentes: rediseño global de tipografía y estética moderna de todo el sistema solicitado por el usuario tras finalizar sus pruebas funcionales; retirar precarga temporal `CHG-0033` antes de entrega final; definir las 3 sedes vacías iniciales (`Senderos`, `CITBE`, `Meraki`) y completar DNI pendientes de la importación real; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0039

Corrección de error HTTP 500 por timeout 30s en PHP portátil, bloqueo estricto ante DNI de otro paciente y tarjeta profesional interactiva de verificación documental:

- **Corrección HTTP 500 en guardado con adjunto**: agregado `max_execution_time=120` en `.runtime/php/php.ini` y optimizado el autoload de Composer (`composer dump-autoload -o`, `8396` clases), eliminando el `FatalError: Maximum execution time of 30 seconds exceeded` en Windows NTFS.
- **Bloqueo en servidor por conflicto de identidad**: `DocumentExtractionService` expone `matched.detected_dni`; `PatientAuthorizations::save()` y `InvoiceDirectory::save()` bloquean el guardado con `ValidationException` (y deshabilitan el botón de guardar en UI) cuando el archivo verificado corresponde a otro DNI distinto al paciente destino. Además, cambiar un archivo adjunto limpia automáticamente la verificación previa.
- **Tarjeta profesional de verificación documental**: reemplazada la caja `.notice` amarilla de texto plano por `.verification-card` (`is-ok` verde / `is-warn` ámbar / `is-error` rojo) con barra de identidad del paciente (`.verification-match-bar`), grilla clave/valor estructurada (`.verification-kv-grid`) separando datos del archivo vs. ficha, lista de faltantes y botón `Verificar` destacado.

Verificación final: Pint, `npm run build` (`61` módulos) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **254 pruebas / 2.268 aserciones (`57,76 s`)** y MySQL real `gestion_fono_validation` **254 / 2.268 (`01:05,244`)**. QA aislado en `8090`: bloqueo con PDF de otro DNI (`99887766`), limpieza al cambiar archivo, tarjeta verde `.is-ok`, guardado con adjunto HTTP `200` sin `500`, persistencia tras recarga y `0` desbordes en `1440/390/320` con `0` errores JS. QA detenido; principal `8088` reiniciado y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0039.md`.

Pendientes vigentes: rediseño global de tipografía y estética moderna de todo el sistema solicitado por el usuario tras finalizar sus pruebas funcionales; retirar precarga temporal `CHG-0033` antes de entrega final; definir las 3 sedes vacías iniciales (`Senderos`, `CITBE`, `Meraki`) y completar DNI pendientes de la importación real; y respaldo/restauración + preparación de despliegue en Hostinger.

## Entrega funcional anterior — CHG-0038

Mejora UX de verificación documental y soporte CA TLS para Gemini API en **Facturas** y **Autorizaciones**:

- **Soporte CA TLS para Gemini API (`composer/ca-bundle` v1.6.2)**: `DocumentExtractionService::callGemini()` utiliza `CaBundle::getSystemCaRootBundlePath()` en Guzzle/HTTP y diferencia errores HTTP `401/403`, `429`, `400/404` y `ConnectionException` en avisos claros en español sin exponer `GEMINI_API_KEY`.
- **Separación explícita Ficha vs. Archivo (`DocumentExtractionService`)**: `extractInvoice()` y `extractAuthorization()` devuelven `extracted_keys`, `profile_keys`, `missing_keys` y `profile_summary` independientes de `detected`.
- **Marcado visual por campo y modal en 3 pasos**: `<x-form-field :state>` y estilos en `resources/css/app.css` muestran junto a cada label `✓ Leído del archivo`, `Falta completar` (se limpia reactivamente al completar y salir del campo o seleccionar opción) o `De la ficha`. El modal de **Autorizaciones** se organiza en `1. Adjuntar y verificar autorización`, `2. Datos propios de la autorización (del comprobante)` y `3. Datos del paciente (de la ficha · editar solo si difiere)`.

Verificación final: Pint (`DocumentExtractionService.php`, `DocumentVerificationTest.php`), `npm run build` (`61` módulos) y `view:cache`/`view:clear` aprobados. Suites secuenciales completas: SQLite **253 pruebas / 2.256 aserciones (`66,22 s`)** y MySQL real `gestion_fono_validation` **253 / 2.256 (`01:06,560`)**. QA aislado en `8090`: verificación con PDFs parciales de Autorización y Factura C, separación archivo/ficha, limpieza reactiva de `Falta completar`, persistencia tras recarga y `0` desbordes en `1440/390/320` con `0` errores JS. QA detenido; principal `8088` reiniciado y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0038.md`.

Pendientes vigentes: retirar precarga temporal `CHG-0033` antes de entrega final; definir si se eliminan las 3 sedes vacías iniciales (`Senderos`, `CITBE`, `Meraki`) y completar los `pendientes_revision` de la importación real cuando estén los DNI; verificar `GEMINI_API_KEY` en `.env` si se requiere lectura automática de escaneos/imágenes; y scripts de respaldo/restauración local al preparar producción en Hostinger.

## Entrega funcional anterior — CHG-0037

Carga guiada con verificación documental en **Facturas** (`/facturas`, alta de Factura C + Planilla de asistencia opcional) y **Autorizaciones** (`/pacientes/{id}/autorizaciones`):

- Lectura híbrida de solo lectura (`DocumentExtractionService`) mediante `smalot/pdfparser` en PHP para PDFs digitales locales y Gemini API opcional (`GEMINI_API_KEY` en `.env`) para imágenes o PDFs escaneados.
- Cruza automáticamente por DNI/nombre contra `Paciente`, por CUIT/nombre contra `ObraSocial`, toma la sede de la ficha, sugiere `Autorizacion` vigente, valida coincidencia de paciente/cobertura e informa explícitamente datos detectados, advertencias y campos faltantes para completar en el mismo modal antes de confirmar.
- Al guardar, conserva automáticamente los originales vía `InvoiceAttachmentService` (Factura C en `media` de la factura) y `DocumentService` (Planilla de asistencia en `documentos_periodo` tipo `asistencia` y original de autorización tipo `autorizacion`).

Verificación final: Pint, `npm run build` (`61` módulos) y `view:cache`/`view:clear` aprobados tras el ajuste final del parser (`\h*[:#]\h*`). Suites secuenciales completas: SQLite **252 pruebas / 2.231 aserciones (`53,70 s`)** y MySQL real `gestion_fono_validation` **252 / 2.231 (`01:11,035`)**. QA aislado en `8090` (admin y profesional): carga guiada con PDF de autorización y PDF parcial de factura + planilla, conservación de adjuntos tras recarga, `0` desbordes en `1440/768/390/320` y `0` errores JS. QA detenido; principal `8088` y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0037.md`.

Pendientes vigentes: retirar precarga temporal `CHG-0033` antes de entrega final; definir si se eliminan las 3 sedes vacías iniciales (`Senderos`, `CITBE`, `Meraki`) y completar los `pendientes_revision` de la importación real cuando estén los DNI; y scripts de respaldo/restauración local al preparar producción en Hostinger.

## Entrega funcional anterior — CHG-0036

Limpieza de textos/paneles obsoletos y código de plantilla Laravel Breeze/Volt sin uso:

- Retirado el bloque `Módulos pendientes` de `/inicio` (`resources/views/dashboard.blade.php`) y actualizado el aviso en `resources/views/components/receipt-deadline.blade.php` para reflejar el módulo Recibos ya operativo.
- Eliminados 27 archivos de plantilla Breeze/Volt sin uso (`routes/auth.php`, `Auth/VerifyEmailController`, `Livewire/Actions/Logout`, `Livewire/Forms/LoginForm`, `App\Models\User`, vistas/layouts/componentes Breeze), conservando intactos `Usuario`, los layouts/componentes Tabler propios, `VoltServiceProvider` y `NotificacionSistema`.

Verificación final: `npm run build` (`61` módulos), `view:cache`/`view:clear` y `route:list` (`41` rutas) aprobados. Suites secuenciales completas: SQLite **247 pruebas / 2.169 aserciones (47,15 s)** y MySQL real `gestion_fono_validation` **247 / 2.169 (00:52,868)**. Principal `8088` y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0036.md`.

## Entrega funcional anterior — CHG-0035

Correcciones contables y reemplazos administrativos sin NC implementados y auditados en backend transaccional, auditoría atómica y vistas Livewire/Tabler (solo administración; profesional en solo lectura):

1. **Desimputar imputaciones de cobros (`CollectionService::deallocate`, `/cobros`):** anula una imputación errónea con motivo obligatorio (`min:5`), confirmación explícita, versión de concurrencia y `cobros_mutex`, devolviendo el saldo disponible a la acreditación bancaria, restaurando `fac_estado` desde la última `Presentacion` (o `emitida`) y anulando/auditando la tarea `ReciboCobro` solo si nunca tuvo envíos, eventos ni adjuntos. Bloquea explícitamente si la factura tiene `ComisionDetalle` o recibo `enviado`/`confirmado`/con eventos o adjuntos.
2. **Reabrir recibos confirmados (`ReceiptTrackingService::reopen`, `/recibos`):** migración incremental `2026_11_28_000001_extend_receipt_events_for_reopen` amplía `recibos_eventos.rce_estado` con `'reabierto'` preservando triggers `rce_no_update` / `rce_no_delete` en SQLite y MySQL. Permite devolver un recibo `confirmado` a `enviado` con motivo obligatorio e historial inmutable, ajustando la validación cronológica posterior a la última reapertura.
3. **Reemplazo administrativo sin NC (`InvoiceReplacementService::link`, `/facturas`):** permite vincular un comprobante de reemplazo desde `FC` exigibles sin `notaCredito` ni movimientos contables, además del reemplazo con `NC` total en `anulada_nc`.

Verificación final: migración aplicada a `gestion_fono` (61,83 ms) y regeneración de `BASE_DE_DATOS.md`/`DER.md`/`DER.mmd` (`22` tablas). Pint, `npm run build` (`61` módulos) y `view:cache`/`view:clear` aprobados tras el ajuste final en Blade (`wire:key` en modal de reemplazo tras hallazgo de QA). Suites secuenciales completas: SQLite **247 pruebas / 2.169 aserciones (93,19 s)** y MySQL real `gestion_fono_validation` **247 / 2.169 (01:37,139)**. QA aislado en `8090` (admin y profesional): tres circuitos con bloqueos/validaciones/persistencia tras recarga, `0` desbordes en `1440/768/390/320` y `0` errores JS. QA detenido; principal `8088` y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0035.md`.

## Entrega funcional anterior — CHG-0034

Reporte #1 — **Libro Maestro Consolidado (`.xlsx` multi-hoja con fórmulas)** habilitado en `/reportes/libro-maestro` (menú lateral e Inicio) con descarga en `/reportes/libro-maestro/xlsx`. Genera libro de cinco hojas (`Resumen Ejecutivo`, `Universo Ambulatorio`, `Cobros y Lotes`, `Liquidaciones Clinicas`, `ETP Institucional`) con formato moneda `"$ "#,##0.00`, fórmulas reales `=SUM(...)`, saldos por fila y KPIs vinculados entre hojas, protegiendo todo texto libre contra inyección de fórmulas mediante `DataType::TYPE_STRING`. Filtros opcionales `desde` / `hasta` (`YYYY-MM`) persistentes en URL; solo lectura para administración y profesional con autorización de servidor y cabeceras `private, no-store, nosniff`. Completa los cinco reportes del sistema.

Verificación final: Pint, Vite build (`61` módulos) y vistas Blade aprobados. Suites secuenciales completas: SQLite **243 pruebas / 2.073 aserciones (95,25 s)** y MySQL real `gestion_fono_validation` **243 / 2.073 (95,799 s)**. QA aislado en `8090` (admin y profesional): KPIs, filtro inválido bloqueando descarga, recarga persistente por URL, descarga real `.xlsx` en ambos roles y `0` desbordes en `1440/768/390/320` con `0` errores JS. QA detenido; principal `8088` y MySQL `3308` activos; historial Git local sin remoto ni PR. Ver `cambios/CHG-0034.md`.

## Entrega funcional anterior — CHG-0032

Comisiones ampliadas según las definiciones confirmadas por el usuario: (1) agregados manuales opcionales de **IOMA** y **Particulares** en rendiciones, sumados exactamente al total entregado (`OS + IOMA + Particulares`); y (2) circuito explícito **`+ Anticipo / ajuste`** en `/comisiones` con motivo obligatorio (`min:5`), vinculado a una factura `FC` vigente de la clínica (`anticipada > 0`, `ajuste_saldo >= 0`), control de versión, `cobros_mutex`, idempotencia por UUID/actor/entrada y auditoría atómica, sin compensaciones automáticas ni migraciones.

Verificación final: Pint, Vite build (`61` módulos) y vistas Blade aprobados. Suites secuenciales completas: SQLite **240 pruebas / 2.018 aserciones (50,13 s)** y MySQL real `gestion_fono_validation` **240 / 2.018 (51,025 s)**. QA aislado en `8090` (admin y profesional): rendición normal con IOMA/Particulares (`$ 9.125,75`), anticipo manual con validación de motivo (`$ 5.200,00`), persistencia tras recarga, reflejo en `/reportes/comisiones`, rol profesional solo lectura y `0` desbordes en `1440/390/320` con `0` errores JS. QA detenido; historial Git local sin remoto ni PR. Ver `cambios/CHG-0032.md`.

Pendientes vigentes: libro maestro consolidado en Excel (`.xlsx`, Reporte #1); procedimiento comprobado de respaldo/restauración; notificaciones automáticas adicionales; correcciones/reaperturas contables y reemplazos administrativos sin NC.

## Entrega anterior — CHG-0031 (Pulido integral UX/UI y Dashboard ejecutivo)

Pulido integral del frontend sobre Tabler 1.7.5 y Lucide local sin cambios de esquema, servicios ni reglas de negocio: sidebar/menú móvil agrupado en cuatro secciones (_Clínica_, _Facturación y cobros_, _Reportes_ y _Administración_ según permiso), topbar contextual por ruta y tablero ejecutivo en `/inicio` con cuatro KPIs reales clickeables (_Cartera pendiente_, _Facturado cobrado_, _Recibos pendientes_ y _Pacientes activos_) y _Gestión diaria_ agrupada, conservando alertas de salto cronológico y _Pendientes de recibos_. En `resources/css/app.css` se eliminó el doble indicador `::picker-icon` en `<select class="form-select">`, se corrigieron contraste de `.btn-outline-secondary`, `.notice.error`/`.notice.info`, alineación de `.agenda-controls`, grillas `.financial-summary` (`auto-fit`), `tabular-nums` y apilado móvil de `.stat-grid` bajo `575.98px`.

Verificación final: `npm run build` (`61` módulos) y vistas Blade tras correcciones finales; SQLite **237 pruebas / 1.962 aserciones** (97,47 s) y MySQL real `gestion_fono_validation` **237 / 1.962** (95,254 s); QA visual multi-módulo en `8090` (10 rutas × `1440/768/390/320`, modal de Facturas, sidebar colapsado, menú móvil, rol profesional y re-verificación de capturas tras el último CSS) con `scrollDeltaX = 0` y `0` errores JS de consola. QA detenido; historial Git local sin remoto ni PR. Ver `cambios/CHG-0031.md`.

## Última entrega funcional — CHG-0030

Balanza mensual — Cobrado vs. En Auditoría + ETP Institucional (Reporte #5 de la especificación) habilitada en `/reportes/balanza` (menú lateral e Inicio) con exportación PDF A4 horizontal en `/reportes/balanza/pdf`. Agrupa facturas `FC` vigentes por período prestacional (`YYYY-MM` descendente), excluyendo `NC`, `anulada_nc` y `reemplazada`, separando **Ambulatorio** y **ETP Institucional**, y **Cobrado** frente a **En auditoría / pendiente** (con visibilidad de facturas `observada` y enlace a `/cartera?periodo=YYYY-MM`). Filtros persistentes por URL (`desde`, `hasta`, `cobertura`, `clinica`). Aritmética exacta en centavos (`BigInteger`), sin escrituras ni migraciones. Consulta y PDF disponibles para administración y profesional con autorización de servidor y cabeceras `private, no-store, nosniff`.

Verificación final: Pint (5 PHP de la entrega), Vite build (61 módulos) y vistas Blade correctos. Suites secuenciales completas: SQLite **237 pruebas / 1.962 aserciones (67,82 s)** y MySQL real `gestion_fono_validation` **237 / 1.962 (84,056 s)**. QA aislado en `8090` con cuentas ficticias (admin y profesional): totales ($ 255.000,00 vigente; Ambulatorio $ 105.000,00; ETP Institucional $ 150.000,00), filtro inválido en español bloqueando PDF sin fallback, recarga persistente por URL, enlace a cartera, PDF A4 horizontal descargado e inspeccionado, y medición sin desbordes en `1440/768/390/320`; consola 0 errores/advertencias. QA detenido; historial Git local sin remoto ni PR. Ver `cambios/CHG-0030.md`.

Pendientes vigentes: libro maestro consolidado en Excel (`.xlsx`, Reporte #1); procedimiento comprobado de respaldo/restauración; y definiciones de negocio previas para anticipos/ajustes/IOMA-particulares, correcciones/reaperturas contables y reemplazos administrativos sin NC. Las secciones siguientes conservan entregas anteriores.

## Entrega funcional anterior — CHG-0029

Auditoría de comisiones por clínica — Pagado vs. Pendiente (Reporte #3 de la especificación) habilitada en `/reportes/comisiones` (menú lateral e Inicio) con exportación PDF A4 horizontal en `/reportes/comisiones/pdf`. Agrupa por clínica las rendiciones pagadas (`LiquidacionClinica` + detalle de ítems con fecha, hoja, base neta, porcentaje histórico y enlaces a rendición/FC) junto a las FC cobradas completas pendientes de comisión normal (reutilizando `CommissionService::pendingQuery`/`candidate`, excluyendo NC/anuladas/reemplazadas y nunca usando porcentaje actual ante falta de `fac_contexto`). Filtros por clínica (`clinica`) y rango de fecha de rendición (`desde`, `hasta`) persistentes por URL. Aritmética exacta en centavos (`BigInteger`), sin prorrateo de retenciones ni estimación de pasivo adeudado, sin escrituras ni migraciones. Consulta y PDF para administración y profesional con autorización de los tres dominios en servidor y cabeceras `private, no-store, nosniff`.

Verificación final: Pint (5 PHP de la entrega), Vite build (61 módulos) y vistas Blade correctos. Suites secuenciales completas: SQLite **233 pruebas / 1.900 aserciones (66,97 s)** y MySQL real `gestion_fono_validation` **233 / 1.900 (78,693 s)**. QA aislado en `8090` con cuentas ficticias (admin y profesional): totales, filtro inválido en español bloqueando PDF sin fallback, recarga persistente por URL, 4 enlaces cruzados, PDF A4 horizontal descargado e inspeccionado, y medición sin desbordes en `1440/768/390/320`; consola 0 errores/advertencias. QA detenido; historial Git local sin remoto ni PR. Ver `cambios/CHG-0029.md`.

Pendientes vigentes: libro maestro Excel y balance mensual; procedimiento comprobado de respaldo/restauración; y definiciones de negocio previas para anticipos/ajustes/IOMA-particulares, correcciones/reaperturas contables y reemplazos administrativos sin NC. Las secciones siguientes conservan entregas anteriores.

## Entrega funcional anterior — CHG-0028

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
