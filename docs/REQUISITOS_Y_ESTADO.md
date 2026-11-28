# Gestión fonoaudióloga: base de requisitos

Revisión: 19/11/2026. Documento de trabajo; no acredita implementación.

## Fuentes recuperadas
- Proyecto de ChatGPT «Gestión fonoaudióloga».
- Conversaciones «Construcción Fase Uno» y «Crear sistema fonoaudiología», y registros técnicos asociados.
- Instrucción actual: implementar en C:\xampp\htdocs\fonoaudiologia y discutir las dudas sin inventar reglas ni datos.

## Alcance confirmado
Sistema para la Lic. María Florencia Guzmán, M.P. 6835, administrado por Iván Novak.
- Usuarios administrador y profesional, con permisos diferenciados.
- Configuración fiscal, profesional y operativa editable.
- Clínicas, obras sociales, pacientes y resoluciones arancelarias.
- Seguimiento por paciente y período prestacional, con originales adjuntos e historial.
- Autorizaciones con vigencia, prestaciones, sesiones y condiciones. La extracción automática es una función prevista, todavía no implementada: los datos requieren confirmación y los faltantes o dudosos quedan pendientes de validar.
- Una autorización puede respaldar varios períodos. La frecuencia semanal no se convierte automáticamente en una cantidad mensual fija.
- Las planillas de asistencia se completan y firman fuera del sistema; se adjuntan como imagen o PDF. No se leen ni validan automáticamente firmas o tokens. Las sesiones a facturar se confirman manualmente.
- Facturas C y notas de crédito, reemplazos sin doble conteo, presentaciones y observaciones de obras sociales.
- Decisión confirmada el 19/11/2026: las facturas se emiten en ARCA y después se cargan al sistema. La primera versión no requiere emisión mediante conexión a ARCA.
- Plantillas editables de descripción por obra social y copia histórica de los datos usados en cada comprobante.
- Facturación ambulatoria y facturación institucional mensual ETP.
- Cobros bancarios, retenciones e imputación de una transferencia a varias facturas, conservando OP y referencia de lote.
- Recibos requeridos por obras sociales y alertas de vencimiento.
- Comisiones por clínica, prevención de duplicados, anticipos, saldos a favor y ajustes; cuadre con IOMA y particulares.
- Alertas de períodos anteriores pendientes cuando ya se cobró uno posterior; notificaciones y auditoría de cambios.
- Libro maestro Excel y reportes PDF de cartera, cobros, comisiones y balance mensual.
- Interfaz en español, adaptable a celular y escritorio; PWA prevista.
- Asistente de IA previsto para una fase posterior, con propuestas sujetas a confirmación.

## Parámetros indicados en el alcance anterior
Senderos 25%, CITBE 30%, Meraki 25%, Consultorio Propio 0%, ETP Institucional 0%. Porcentajes configurables; conservar historia al modificarlos.
No completar CUIT, aranceles, portales, credenciales, retenciones ni plazos faltantes con valores supuestos.

## Arquitectura solicitada previamente
- Ejecución nativa, sin Docker ni Sail.
- Laravel 11, Livewire 3, Tailwind y Alpine fueron la base pedida originalmente. La versión definitiva del framework sigue pendiente de revisión antes de instalar dependencias.
- PHP 8.3+ y MySQL 8 fueron los requisitos originales.
- Importes DECIMAL(12,2), porcentajes DECIMAL(5,2); no FLOAT ni DOUBLE para cálculos monetarios.
- Tablas y columnas en español con prefijos por tabla, incluidos identificadores y marcas de tiempo.
- Servicios transaccionales, validación de entradas, políticas de acceso, integridad referencial y auditoría.
- MediaLibrary para adjuntos, exportación Excel y PDF fueron paquetes/funciones solicitados. Verificar compatibilidad con las versiones definitivas.

## Fases previstas
1. Base, acceso, configuración y esquema.
2. Pacientes, catálogos, autorizaciones, comprobantes, presentaciones y adjuntos.
3. Cobros por lotes, imputaciones y recibos.
4. Comisiones, anticipos y controles de duplicados.
5. Tablero y reportes.
6. Validación integral de los circuitos.
7. Asistente de IA.
Validar cada fase antes de continuar. La especificación no equivale a código terminado.

## Estado comprobado localmente
- La carpeta de destino estaba vacía antes de crear esta documentación.
- No se localizó Gestion_Fono_Fase_1.zip ni archivos con nombre relacionado con gestión/fono o fono/fase en Descargas, Documentos o Escritorio.
- Una conversación anterior afirma que existe un ZIP con la Fase 1 y pruebas aprobadas. El archivo no fue inspeccionado en esta sesión y esas pruebas no fueron reproducidas.
- XAMPP: PHP CLI 8.0.12 y cliente MariaDB 10.4.21. Esto no satisface las versiones originalmente pedidas. La versión del servidor de base de datos en ejecución no se verificó.
- Node y npm están disponibles en PATH. PHP y Composer no se encontraron en PATH; PHP fue ejecutado desde C:\xampp\php\php.exe. No se concluye que Composer no exista en otra ubicación.
- No se instalaron dependencias, modificaron servicios ni crearon bases de datos.

## Decisiones pendientes de discutir
- Recuperar el ZIP previo o autorizar reconstruir la base si no está disponible.
- Entorno de ejecución y versiones definitivas; no actualizar ni reemplazar XAMPP sin acordar el cambio, porque contiene otros proyectos.
- Reglas de pagos parciales y criterio de factura totalmente cobrada.
- Base de cálculo de comisión: bruto, neto, retenciones, cobro parcial y redondeo.
- Tratamiento exacto de anticipos, ajustes y saldo absorbido; alcance de la unicidad paciente/período cuando existan varias facturas o clínicas.
- Criterios de validación de sesiones y montos según autorización; diferencias contra el comprobante real y resolución vigente.
- Datos fiscales, plazos y reglas particulares de obras sociales pendientes de respaldo.
- Tecnología y alcance de extracción documental, costos y condiciones de uso si requiere un proveedor externo.
- Matriz definitiva de permisos del profesional y administrador.

Las decisiones pendientes no deben convertirse en reglas implementadas por suposición.


## Actualización de implementación 19/11/2026

La instrucción posterior del usuario fue avanzar con una nueva base sin depender del ZIP anterior. Autorizó usar Laravel con soporte. Se implementó la Fase 1 sobre Laravel 12, PHP 8.3 y MySQL 8.4 aislados del XAMPP original. Ver README.md y VALIDACION_FASE_1.md para el estado comprobado. Los puntos anteriores describen el relevamiento inicial, no el estado final.


## Actualización CHG-0003
Pacientes y autorizaciones manuales están implementados: DNI único, múltiples vigencias/coberturas, renovación vinculada e historial visible. Validación final 64 pruebas / 440 aserciones en ambos motores. Adjuntos/OCR y comprobantes aún pendientes. Consultar CONTEXTO_ACTUAL.md para retomar; los relevamientos iniciales anteriores son antecedentes.

## Actualización CHG-0004
Horarios semanales por paciente, duración 30/45/60 minutos, vigencias, autorización opcional, agenda semanal, control de superposición global y auditoría implementados. El usuario confirmó en CHG-0005 que este sistema es para una sola profesional y utiliza agenda única. La variante para varios profesionales es futura y podrá reutilizar las reglas comunes; no está implementada. Validación 83 pruebas / 578 aserciones por motor y prueba concurrente adicional. Ver CONTEXTO_ACTUAL.md.

## Actualización CHG-0007
Adjuntos privados implementados con MediaLibrary: documentos mensuales y originales por autorización, visor PDF/imagen, descarga, filtros, auditoría y contexto histórico. Excepción técnica media aprobada por el usuario. 104 pruebas / 694 aserciones en ambos motores y QA escritorio/celular. OCR e integración contable de comprobantes siguen pendientes; consultar CONTEXTO_ACTUAL.md.

## Actualización CHG-0008
Registro FC ya emitidas en ARCA, ambulatorias/institucionales, contexto histórico, importes exactos, advertencias y adjuntos propios privados. El usuario confirmó conservar valores reales ante diferencias y NC de anulación total únicamente. NC vincula FC y excluye ambas de exigibles; presentaciones agregan historia y estado sin equivaler a cobro. Administración registra, profesional consulta. 117 pruebas / 852 aserciones por motor, build/vistas y QA escritorio/celular. Reemplazos vinculados, NC parciales, OCR, cobros/comisiones y reportes siguen pendientes; el contexto actual es la fuente de estado.

## Actualización CHG-0009
Vínculo entre FC existentes respaldado por NC total implementado, con comparación previa, motivo, confirmación, actor/fecha, auditoría atómica, versiones y control de ciclos. Conservación de originales/contexto/importes, navegación en ambos sentidos y exclusión de la anterior de exigibles. Reemplazo administrativo sin NC consultado, todavía sin habilitar. 127 pruebas / 936 aserciones por motor SQLite/MySQL, prueba concurrente adicional y QA escritorio/celular. CONTEXTO_ACTUAL.md contiene el estado para retomar.


## CHG-0012 — 20/11/2026
Registro e imputación de cobros habilitados según decisiones confirmadas: pagos parciales, neto más retenciones documentadas, varios comprobantes por transferencia, fondos sin asignar visibles, saldos exactos y originales bancarios privados. Registro/consulta por roles, enlaces a FC e historial. Recibos y alertas no están habilitados en esta entrega; su plazo se confirmó desde acreditación en horas corridas. Ajustes, devoluciones, comisiones, anticipos y reportes conservan sus pendientes. CONTEXTO_ACTUAL.md es la fuente de estado vigente.

## CHG-0014 — 20/11/2026
Fecha límite de recibo visible en detalle de Cobros desde snapshot y hora de acreditación. No hay todavía generación, originales de recibos o registro de entrega. Consultas pendientes: recibo por parcial/al completar FC y documento externo/generación propia. Regresión 147 pruebas / 1.116 aserciones por motor; ver CONTEXTO_ACTUAL.md y cambios/CHG-0014.md.

## CHG-0015 — aclaración vigente del usuario
No se admiten pagos parciales de facturas ni fraccionar una comisión individual. Una rendición puede incluir 6 de 8 comisiones completas y conservar 2 pendientes; módulo de comisiones todavía sin activar. CHG-0015 sustituye la interpretación anterior sobre parciales de CHG-0012. Cobros implementa selección de FC completas, importes del servidor, saldo suficiente, atomicidad/historial, con Tabler y márgenes comunes reforzados. Se preserva el historial anterior; documento/origen del recibo sigue pendiente.

## Actualización CHG-0016
Detector de saltos cronológicos implementado en /alertas y visible en Inicio/Facturas. Solo compara períodos del mismo paciente con deuda exigible y cobro posterior íntegramente respaldado por imputaciones. Incluye navegación a ambos comprobantes, filtros y paginación, consulta profesional y administrador. No activa notificaciones persistidas, emails ni reglas de recibos no acordadas. Regresión: 157 pruebas / 1.183 aserciones en ambos motores y QA aislado; ver CONTEXTO_ACTUAL.md.

## Actualización CHG-0017
Cola de tareas de recibos habilitada para nuevas imputaciones de coberturas con requisito histórico explícito. Consulta de plazos/historia, filtros y navegación en /recibos. Emisión, adjuntos y entrega permanecen pendientes de definir origen del recibo. Sin incorporar pagos anteriores automáticamente; estados de solicitud/envío no se simulan.

## Actualización CHG-0018
Requisito y canal de recibo dependen de cada cobertura, confirmado por el usuario. Configuración portal/email, destino e instrucciones habilitada; copia histórica al acreditar visible en Cobros/Recibos. Word con detalle de lo cobrado es un requisito posible según cobertura. La preparación externa o generación interna de ese Word sigue consultada; no implementada por suposición.

## Actualización CHG-0019
Usuario confirma recibo preparado externamente y solicita adjuntar; formatos/plantillas para más adelante. Originales Word DOCX/PDF/JPEG/PNG habilitados en detalle de Recibos: almacenamiento privado, múltiples originales, consulta/descarga, idempotencia y auditoría; sin modificar estado de entrega. Emisión y registro de envío/confirmación no se simulan.

## Actualización CHG-0020
Reporte original #4 de cartera pendiente por paciente implementado: consulta con filtros, resumen de todas las coincidencias, PDF A4 horizontal con grupos/subtotales/portales y alertas de salto. Acceso desde menú e Inicio. Datos de comprobantes históricos y contactos actuales diferenciados, institucionales separadas por sede/cobertura; fondos bancarios sin imputar no cancelan deuda. No emite comprobantes fiscales ni habilita otros reportes, Excel o comisiones por extensión.

## Actualización CHG-0021
Bandeja de recibos en Inicio con tres categorías y acceso directo filtrado; plazos históricos, estados terminales excluidos, filtros URL validados/persistentes y limpieza disponible. No envía recibos ni implementa registro de entrega/confirmación. Conteos/etiquetas/filtros comparten reloj a segundos.

Usuario confirma base de comisión en neto transferido y entrada manual del importe final acordado. Ejemplo FC100.000/neto90.000/retenciones10.000/comisión25% => base90.000,referencia22.500. Sustituye la duda sobre bruto/neto y redondeo automático. Atribución por FC en lote, anticipos, ajustes/saldos siguen por definir; comisiones no habilitadas por esta entrega.

## Actualizaciones CHG-0025 a CHG-0034
Seguimiento manual de presentación Enviada/Recibida e informes privados, entrega/confirmación de recibos y rendiciones normales completos según respuestas del usuario. Neto por FC manual sin prorrateo; final de comisión manual incluso con 0 %, selección de ítems completos, agregados manuales IOMA/Particulares sumados al total de hoja y registro manual con motivo de anticipos y ajustes de saldo sin compensaciones automáticas (`CHG-0032`). Los cinco reportes obligatorios (Libro maestro Excel #1, Cobros/Comisiones/Recibos #2, Auditoría de comisiones #3, Cartera pendiente #4 y Balanza mensual #5) están completos y verificados junto al pulido UX/UI (`CHG-0031`). Respaldo/restauración, correcciones contables y reemplazos sin NC continúan pendientes. CONTEXTO_ACTUAL.md conserva evidencia vigente y límites; las secciones anteriores son antecedentes.
