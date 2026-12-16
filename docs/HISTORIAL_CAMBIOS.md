# Historial de cambios, commits y PR

Cada entrega tiene un identificador CHG independiente de GitHub. Los commits locales son recuperables. No se inventan PR: se agrega número/enlace solo después de crearlo realmente.

| Cambio | Fecha | Alcance | Validación / estado | PR |
|---|---|---|---|---|
| CHG-0000 | 19/11/2026 | Base entregada de Fase 1; primer commit local | 28 pruebas / 278 aserciones en SQLite y MySQL, build y recorrido de navegador; ver VALIDACION_FASE_1.md | No creado; sin remoto |
| CHG-0001 | 19/11/2026 | Reglas permanentes y memoria técnica del sistema | Reglas activas; arquitectura, 19 entidades, DER y diccionario contrastados con MySQL | No creado; sin remoto |
| CHG-0002 | 19/11/2026 | Gestión de pacientes y relaciones existentes | Núcleo verificado: 45 pruebas / 354 aserciones en SQLite y MySQL; build y QA escritorio/móvil. Duplicados DNI pendientes; ver cambios/CHG-0002.md | No creado; sin remoto |
| CHG-0003 | 19/11/2026 | DNI único; autorizaciones manuales, renovaciones, cobertura histórica y auditoría visible | 64 pruebas / 440 aserciones en SQLite y MySQL; build, vistas y QA escritorio/móvil; ver cambios/CHG-0003.md. Resuelve la consulta de DNI de CHG-0002 | No creado; sin remoto |
| CHG-0004 | 19/11/2026 | Horarios semanales 30/45/60, agenda por semana, autorizaciones, control de superposición e historial | 83 pruebas / 578 aserciones en SQLite y MySQL; concurrencia real de dos procesos, build/vistas y QA escritorio/móvil; ver cambios/CHG-0004.md | No creado; sin remoto |
| CHG-0005 | 19/11/2026 | Usuario confirma una sola profesional; consulta de agenda resuelta y reutilización futura documentada | Solo documentación, diff revisado; sin cambios de ejecución ni esquema | No creado; sin remoto |
| CHG-0006 | 19/11/2026 | Preparación parcial: validación de archivos y propuesta de adjuntos privados | Integración sin activar; decisión estructural de MediaLibrary pendiente. Ver cambios/CHG-0006.md | No creado; sin remoto |
| CHG-0007 | 19/11/2026 | MediaLibrary privado, documentos por período y originales de autorización; excepción aprobada | 104 pruebas / 694 aserciones en SQLite/MySQL, build, vistas y QA escritorio/móvil. Ver cambios/CHG-0007.md | No creado; sin remoto |
| CHG-0008 | 19/11/2026 | FC externas, advertencias, NC totales, presentaciones y originales privados, ambulatorio/institucional | 117 pruebas / 852 aserciones por motor SQLite/MySQL, build, vistas y QA escritorio/móvil; ver cambios/CHG-0008.md | No creado; sin remoto |
| CHG-0009 | 19/11/2026 | Reemplazo de FC con NC total, comparación y auditoría; control de ciclos y versiones | 127 pruebas / 936 aserciones por motor, concurrencia MySQL con dos procesos, build/vistas y QA escritorio/móvil; ver cambios/CHG-0009.md | No creado; sin remoto |
| CHG-0010 | 19/11/2026 | Interfaz minimalista común, navegación móvil completa, Lucide local, acceso/inicio/PWA | 127 pruebas / 936 aserciones por motor SQLite/MySQL, build/vistas correctos. QA: 39 recorridos en 1440/390/360 sin desbordes ni errores inesperados; ver cambios/CHG-0010.md | No creado; sin remoto |
| CHG-0012 | 20/11/2026 | Acreditaciones, retenciones, lotes 1:N/parciales, saldos, estado cobrada y originales privados | 139 pruebas / 1.079 aserciones por motor; concurrencia real, build/vistas, QA escritorio/móvil; ver cambios/CHG-0012.md | No creado; sin remoto |

| CHG-0013 | 20/11/2026 | Tabler 1.7.5 real; márgenes responsive, tablas alcanzables, formularios agrupados y acciones visibles | 139 pruebas / 1.079 aserciones en SQLite y MySQL; build/vistas, npm audit, QA funcional y reflow; ver cambios/CHG-0013.md | No creado; sin remoto |

| CHG-0014 | 20/11/2026 | Consulta del plazo histórico de recibo en Cobros; UTC/local y sin suponer datos antiguos | 147 pruebas / 1.116 aserciones en SQLite y MySQL; build/vistas y QA 1440/768/360; circuito completo pendiente de dos decisiones | No creado; sin remoto |

| CHG-0015 | 20/11/2026 | Aclaración vigente: FC/comisión individual completas; cobros por selección y layout común Grid | 150 pruebas / 1.132 aserciones por motor, concurrencia, build/vistas; 77 verificaciones responsive y QA funcional; ver cambios/CHG-0015.md | No creado; sin remoto |

| CHG-0016 | 20/11/2026 | Detector de saltos de cobro, consulta y enlaces con contexto histórico | 157 pruebas / 1.183 aserciones en SQLite y MySQL; build/vistas, QA y 21 verificaciones responsive; ver cambios/CHG-0016.md | No creado; sin remoto |

| CHG-0017 | 20/11/2026 | Tareas automáticas de recibos con plazo histórico, unicidad e historial; consulta admin/profesional | 168 pruebas / 1.239 aserciones por motor; concurrencia real, reversión MySQL, build/vistas y QA responsive; ver cambios/CHG-0017.md | No creado; sin remoto |

| CHG-0018 | 20/11/2026 | Canal, destino e instrucciones de recibo por cobertura y copia histórica en acreditación | 173 pruebas / 1.274 aserciones por motor; build/vistas, QA y revisión responsive; ver cambios/CHG-0018.md | No creado; sin remoto |

| CHG-0019 | 20/11/2026 | Originales externos de recibos: DOCX/PDF/imágenes privados, descarga, permisos e historial | 181 pruebas / 1.329 aserciones por motor; concurrencia, build/vistas y QA de carga/descarga/responsive; ver cambios/CHG-0019.md | No creado; sin remoto |

| CHG-0020 | 20/11/2026 | Cartera pendiente y PDF horizontal por paciente, subtotales/contactos/alertas y filtros | 187 pruebas / 1.391 aserciones en SQLite (30,34 s) y MySQL (47,827 s), secuenciales; Pint, build y vistas correctos; QA funcional/responsive y PDF multipágina; ver cambios/CHG-0020.md | No creado; sin remoto |

| CHG-0021 | 20/11/2026 | Bandeja de recibos en Inicio, criterio temporal compartido y filtros URL; confirmación base neta/importe manual para futuras comisiones | 192 pruebas / 1.454 aserciones en SQLite (26,97 s) y MySQL (50,832 s), secuenciales; Pint, build y vistas correctos; QA funcional/roles/responsive; ver cambios/CHG-0021.md | No creado; sin remoto |

| CHG-0022 | 21/11/2026 | Configuración workspace de agentes Gemini Argon, implementador liviano y revisor técnico; instrucciones, prompt y skill de trabajo | Archivos `.github` creados y frontmatter válido; API key de Gemini conservada en SecretStorage; prueba de respuesta y selección de modelos pendiente desde el selector de VS Code | No creado; sin remoto |

| CHG-0023 | 21/11/2026 | Reparación de modelos Gemini en agentes VS Code: eliminado `gemini-4-argon`, modelos reales confirmados y clave sincronizada fuera de Git | API Gemini validada por llamada mínima; el modelo estable `gemini-2.5-flash` responde. Frontmatter y SecretStorage conservados; recarga final del selector pendiente | No creado; sin remoto |

| CHG-0025 | 21/11/2026 | Seguimiento de envío/recepción/control de FC, informes privados y 0 % inicial en clínicas | SQLite y MySQL secuenciales: 197 / 1.534 por motor; build/vistas/Pint modificado; reversión protegida, QA roles/recarga/descarga y 320..1440. Ver cambios/CHG-0025.md | Commit local identificado por CHG-0025; sin remoto ni PR |

| CHG-0026 | 21/11/2026 | Entrega/confirmación manual de recibos, historial inmutable y constancia opcional | SQLite/MySQL 206 / 1.618 por motor; concurrencia tres escenarios; build/vistas/Pint modificado; QA roles, filtros/bandeja/recarga y 320..1440. Ver cambios/CHG-0026.md | Commit local identificado por CHG-0026; sin remoto ni PR |

| CHG-0027 | 21/11/2026 | Comisiones normales y rendiciones completas por selección; neto manual por FC sin prorrateo, final manual incluso 0 %, historia y comprobantes privados | SQLite/MySQL 222 / 1.770 por motor; cuatro casos concurrentes MySQL; migración conservadora, build/vistas/Pint; QA de pago/pendiente/roles/adjuntos/hash/enlaces/320..1440. Ver cambios/CHG-0027.md | Historial local CHG-0027 (checkpoint 6deeb02 y entrega normal); sin remoto ni PR |

| CHG-0028 | 28/11/2026 | Reporte #2 de cobros, comisiones y recibos con filtros URL, totales exactos sin doble conteo, enlaces cruzados y PDF A4 horizontal | SQLite (46,05 s) y MySQL real (50,861 s): 228 / 1.835 por motor; Pint, build (61 módulos) y vistas; QA admin/profesional, filtros/recarga/PDF y 320..1440 sin desbordes. Ver cambios/CHG-0028.md | Commit local fc7762d; sin remoto ni PR |

| CHG-0029 | 28/11/2026 | Reporte #3 de auditoría de comisiones por clínica (Pagado vs. Pendiente) con filtros URL, enlaces cruzados y PDF A4 horizontal | SQLite (66,97 s) y MySQL real (78,693 s): 233 / 1.900 por motor; Pint, build (61 módulos) y vistas; QA admin/profesional, filtros/recarga/PDF y 320..1440 sin desbordes. Ver cambios/CHG-0029.md | Commit local c41da6f; sin remoto ni PR |

| CHG-0030 | 28/11/2026 | Reporte #5 de balanza mensual (Cobrado vs. En Auditoría + ETP Institucional) con filtros URL, enlace a cartera y PDF A4 horizontal | SQLite (67,82 s) y MySQL real (84,056 s): 237 / 1.962 por motor; Pint, build (61 módulos) y vistas; QA admin/profesional, filtros/recarga/PDF y 320..1440 sin desbordes. Ver cambios/CHG-0030.md | Commit local 8f81fd0; sin remoto ni PR |

| CHG-0031 | 28/11/2026 | Pulido integral UX/UI sobre Tabler: menú agrupado, topbar contextual, Dashboard ejecutivo con KPIs reales y corrección visual de selects, botones, avisos, agenda y móvil | `npm run build` (61 módulos) y vistas; SQLite/MySQL 237 / 1.962; QA multi-módulo en `1440/768/390/320` + re-verificación de capturas tras último CSS (`scrollDeltaX=0`, 0 errores JS). Ver cambios/CHG-0031.md | Commit local 128a67a; sin remoto ni PR |

| CHG-0032 | 28/11/2026 | Comisiones: agregados manuales IOMA/Particulares sumados al total entregado y circuito manual de anticipos y ajustes de saldo con motivo obligatorio | SQLite (50,13 s) y MySQL real (51,025 s): 240 / 2.018 por motor; Pint, build (61 módulos) y vistas; QA normal+IOMA/Particulares, anticipo con motivo, `/reportes/comisiones`, rol profesional y `1440/390/320` sin desbordes. Ver cambios/CHG-0032.md | Commit local 77070d6; sin remoto ni PR |

| CHG-0033 | 28/11/2026 | Precarga temporal de usuario y contraseña de desarrollo local en `/ingresar` (fuera de Git; retirar antes de entrega final) | Pint, vistas y `PhaseOneTest` (21/330 en SQLite y MySQL); login directo verificado en `8088/ingresar` con 0 errores JS. Ver cambios/CHG-0033.md | Commit local 2d9228b; sin remoto ni PR |

| CHG-0034 | 28/11/2026 | Reporte #1 Libro Maestro Consolidado (`.xlsx` en 5 hojas con fórmulas reales, formato moneda y protección anti-inyección) | SQLite (95,25 s) y MySQL real (95,799 s): 243 / 2.073 por motor; Pint, build (61 módulos) y vistas; `IOFactory` verificando fórmulas/tipos; QA admin/profesional, descarga `.xlsx` y `1440/768/390/320` sin desbordes. Ver cambios/CHG-0034.md | Commit local 618a3d4; sin remoto ni PR |

| CHG-0035 | 28/11/2026 | Correcciones contables: desimputación de cobros con bloqueo ante comisiones/recibos, reapertura inmutable de recibos confirmados y reemplazo administrativo sin NC | Migración `2026_11_28_000001_extend_receipt_events_for_reopen` en MySQL/SQLite + `BASE_DE_DATOS.md`/`DER.md`; Pint, build (`61` módulos), vistas; SQLite (93,19 s) y MySQL real (01:37,139): 247 / 2.169 por motor; QA admin/profesional y `1440/768/390/320` sin desbordes ni errores JS. Ver cambios/CHG-0035.md | Commit local 5a2ef39; sin remoto ni PR |

| CHG-0036 | 28/11/2026 | Limpieza de bloque `Módulos pendientes` en Inicio, aviso de recibos y archivos de plantilla Breeze/Volt sin uso | `npm run build` (`61` módulos), `view:cache`/`view:clear`, `route:list` (`41` rutas); SQLite (47,15 s) y MySQL real (00:52,868): 247 / 2.169 por motor. Ver cambios/CHG-0036.md | Commit local 2724139; sin remoto ni PR |

| CHG-0037 | 12/12/2026 | Carga guiada con verificación documental híbrida (`smalot/pdfparser` + Gemini API opcional) en Facturas (Factura C + Planilla) y Autorizaciones con conservación de adjuntos | Pint, build (`61` módulos), vistas; SQLite (`53,70 s`) y MySQL real (`01:11,035`): 252 / 2.231 por motor; QA en `8090` (admin/profesional, flujo parcial con faltantes y adjuntos) y `1440/768/390/320` sin desbordes ni errores JS. Ver cambios/CHG-0037.md | Commit local b0061b4; sin remoto ni PR |

| CHG-0038 | 12/12/2026 | Soporte CA TLS Gemini (`composer/ca-bundle`), separación archivo vs. ficha del paciente, secciones en Autorizaciones y marcado visual por campo (`Leído del archivo` / `Falta completar` / `De la ficha`) | Pint, build (`61` módulos), vistas; SQLite (`66,22 s`) y MySQL real (`01:06,560`): 253 / 2.256 por motor; QA en `8090` (PDFs parciales, limpieza reactiva, recarga y `1440/390/320` sin desbordes ni errores JS). Ver cambios/CHG-0038.md | Commit local afbceaa; sin remoto ni PR |

| CHG-0039 | 14/12/2026 | Corrección HTTP 500 por timeout 30s (`max_execution_time=120` + autoload optimizado), bloqueo en servidor por DNI de otro paciente y tarjeta profesional `.verification-card` en Autorizaciones y Facturas | Pint, build (`61` módulos), vistas; SQLite (`57,76 s`) y MySQL real (`01:05,244`): 254 / 2.268 por motor; QA en `8090` (bloqueo otro DNI, tarjeta verde/roja, guardado con adjunto HTTP 200, recarga y `1440/390/320` sin desbordes ni errores JS). Ver cambios/CHG-0039.md | Commit local 0a1e870; sin remoto ni PR |

| CHG-0040 | 14/12/2026 | Wizard de 3 pasos en Factura C (comprobante, planilla/informe, resumen y entrega), metodología heredada desde Obras Sociales (`os_presentacion_canal`) y reemplazo restringido solo tras NC total | Migración `2026_12_14_000001_add_presentation_channel_to_coverages` + `BASE_DE_DATOS.md`/`DER.md`; Pint, build (`61` módulos), vistas; SQLite (`32,71 s`) y MySQL real (`01:01,273`): 255 / 2.278 por motor; QA en `8090` (wizard 3 pasos, herencia OS, ocultamiento reemplazo, `1440/390/320` sin desbordes ni errores JS). Ver cambios/CHG-0040.md | Commit local 0d83c58; sin remoto ni PR |

| CHG-0041 | 14/12/2026 | Validación estricta por etapas en Facturación (`maxValidatedStep`), bloqueo ante paciente inexistente o `baja` (`InvoiceService` + extracción + UI) y obligatoriedad de planilla e informe cuando corresponde | Pint, build (`61` módulos), vistas; SQLite (`60,18 s`) y MySQL real (`01:21,063`): 256 / 2.311 por motor; QA en `8090` (bloqueo de saltos, paciente no registrado/baja, planilla e informe obligatorios, `1440/390/320` sin desbordes ni errores JS). Ver cambios/CHG-0041.md | Commit local d4acf10; sin remoto ni PR |

| CHG-0042 | 15/12/2026 | Auditoría CRUD Pacientes: DNI de 7 a 9 dígitos, sesiones >= 1 con mensaje localizado y cancelación automática de horarios activos en Agenda al dar de baja | Pint, vistas; SQLite (`57,65 s`) y MySQL real (`01:47,881`): 257 / 2.332 por motor; QA en `8090` (validaciones, baja cancelando turno en `/pacientes/1/horarios`, `1440/390/320` sin desbordes ni errores JS). Ver cambios/CHG-0042.md | Commit local 7683254; sin remoto ni PR |

| CHG-0043 | 15/12/2026 | Auditoría CRUD Obras Sociales (4 canales: portal/email/whatsapp/otro, requisitos configurables planilla/autorización/informe, CUIT normalizado único, nomenclador > 0) y carga rápida inline de autorización en Facturas | Migración `2026_12_15_000001_extend_coverage_presentation_and_requirements` + `BASE_DE_DATOS.md`; Pint, vistas; SQLite (`115,04 s`) y MySQL real (`02:04,283`): 258 / 2.368 por motor; QA en `8090` (Obras Sociales + carga rápida autorización + herencia WhatsApp + `1440/390/320` sin desbordes ni errores JS). Ver cambios/CHG-0043.md | Commit local CHG-0043; sin remoto ni PR |
| CHG-0044 | 15/12/2026 | Consolidación documental estructural y estándares profesionales (`ESTRUCTURA_SISTEMA.md`, `ESTANDARES_BACKEND.md`, `ESTANDARES_FRONTEND_Y_CRUD.md`, actualización de `ARQUITECTURA.md`, `ENTIDADES.md`, `DISENO_INTERFAZ.md`, `INDICE.md` y verificación en vivo de `BASE_DE_DATOS.md`/`DER.md`) | Solo documentación; `tools/generate-context.php` ejecutado sobre MySQL 8.4.13 (`22` tablas, sin drift), contraste directo contra código fuente y `git diff --stat` limitado a `docs/`. Ver cambios/CHG-0044.md | Commit local 7b15882; sin remoto ni PR |
| CHG-0045 | 15/12/2026 | Auditoría CRUD Catálogos (Clínicas propias con comisión 0 % obligatoria, Resoluciones ordenadas por período con aviso si tienen facturas, Usuarios con búsqueda por email y etiquetas legibles) y consistencia CRUD en `catalog.blade.php` | Pint, build (`61` módulos), vistas; SQLite (`01:40,246`) y MySQL real (`01:57,451`): 261 / 2.398 por motor. QA Chrome bloqueado por falta de `DevToolsActivePort` activo; QA 8090 detenido. Ver cambios/CHG-0045.md | Commit local CHG-0045; sin remoto ni PR |

Consultar git log --oneline para los hashes exactos y git show para la revisión de cada entrega. Los CHG finalizados se anotan también en el mensaje de commit.

Commit de entrega: e50d087 (CHG-0001 y CHG-0002). Una revisión final normalizó finales de archivo y volvió a comprobar el diff; consultar git log para su commit de cierre.

CHG-0003 está conservado en el commit a2ac960. CHG-0004 se identifica por el mensaje del commit local, consultable con git log.

CHG-0011 — Recuperación de acceso local expresamente autorizada, hash/auditoría y login persistente verificados; sin código ni PR. No se registran secretos.

| CHG-0024 | 21/11/2026 | Diagnóstico general y prioridades, sin cambios funcionales | SQLite final secuencial 192 / 1.454; build y auditorías sin avisos; Pint falla formato en 11 archivos. Servicios 8088/3308 sin respuesta; MySQL/navegador pendientes de nueva verificación. Ver cambios/CHG-0024.md | No creado; informe local sin commit propio |
