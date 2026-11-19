# Contexto actual — 19/11/2026

## Entorno
Raíz C:\xampp\htdocs\fonoaudiologia. Laravel 12, Livewire 3, Tailwind, PHP 8.3 y MySQL 8.4 portables. Servidor local 8088, MySQL 3308. No usar el PHP 8.0 ni MariaDB 3306 de XAMPP para ejecutar esta aplicación.

## Entregas verificadas
Fase 1: acceso, roles, configuración, clínicas, obras sociales, resoluciones, usuarios, auditoría y esquema. CHG-0001: reglas permanentes y memoria estructural. CHG-0002: gestión de pacientes, búsqueda/filtros, alta/edición, baja/rehabilitación, permisos y bloqueo de ediciones desactualizadas.

CHG-0003: DNI único por paciente en servicio y base; muchas autorizaciones por paciente, cada una con cobertura y vigencia propias. Carga manual pendiente o validada por una persona, renovación como nuevo registro vinculado, filtros por período, correcciones con motivo y auditoría visible en ficha/autorización. Captura histórica de paciente/cobertura al validar; auditoría conserva contexto de cobertura incluso en borradores. Cambiar cobertura actual nunca modifica autorizaciones anteriores.

Acceso: Pacientes → Autorizaciones. Administrador crea, edita y renueva; profesional consulta. Sin eliminación física. No hay duración anual obligatoria, restricciones de solapamiento ni conversión de sesiones semanales a mensuales inventadas.

## Agenda — CHG-0004 y CHG-0005
Horarios semanales recurrentes implementados en Pacientes → Horarios y /agenda. Una franja por día/sesión, duración explícita 30/45/60 minutos, fin calculado por servidor, sede y vigencia. Agenda única de una profesional con control global entre sedes, confirmado expresamente por el usuario en CHG-0005. La consulta queda resuelta. Una futura variante para varios profesionales reutilizará las reglas comunes, pero requiere asignación y disponibilidad por profesional; no está implementada.

Se rechazan superposiciones con pacientes distintos o el mismo paciente y se admiten turnos contiguos. Solo hay conflicto cuando las vigencias comparten una ocurrencia real del día seleccionado. Autorización opcional del mismo paciente: debe estar validada y cubrir toda la franja; máximo de sesiones semanales cuando esa unidad esté confirmada, sin convertir meses a semanas. Los cambios de autorización incompatibles con horarios se rechazan. Edición/cancelación requieren motivo y conservan auditoría; formularios desactualizados no sobrescriben. Cancelar libera toda la reserva; para finalizar desde una fecha se acorta la vigencia.

AgendaLock serializa escrituras y cambios de autorización mediante la fila interna configuraciones.agenda_mutex. No editar/eliminar esa fila ni exponerla como preferencia. Administrador gestiona; profesional consulta. La agenda no confirma asistencia, no omite feriados ni genera facturas.

## Validación más reciente
104 pruebas / 694 aserciones aprobadas en SQLite y las mismas 104 / 694 en MySQL. Build y vistas correctos. QA aislado: formulario vacío, cargas reales PNG/PDF, recarga, filtro mensual que reutiliza el original anual, visor, descarga y comparación SHA-256 idéntica. Escritorio y celular 390/390 px; consola sin errores/advertencias en el recorrido válido. Cuenta profesional revisada en navegador: consulta/descarga disponibles y carga ausente. Ver cambios/CHG-0007.md.

## Última entrega documental — CHG-0007
El usuario aprobó conservar los nombres oficiales exclusivamente en la tabla técnica media de MediaLibrary. La excepción está registrada en AGENTS. CHG-0006 queda integrado y su consulta cerrada.

Pacientes → Documentos permite carga privada de PDF/JPEG/PNG hasta 10 MiB, filtros por tipo/período/autorización, consulta, visor y descarga original. Una autorización conserva sus originales sin período mensual obligatorio y los comparte al consultar los meses que cubre. Archivos de la autorización es accesible desde su detalle. Otros documentos requieren YYYY-MM y admiten autorización opcional del mismo paciente.

DocumentoPeriodo utiliza MediaLibrary, ruta/nombre generados en servidor, SHA-256 y contexto histórico. No sobrescribe ni borra originales. Cada carga crea otro registro; un token bloqueado evita duplicar una solicitud repetida. Documento/media/auditoría se guardan en transacción y se compensa el directorio UUID de esa carga ante fallos. No reintentar automáticamente transacciones que hayan escrito archivos.

Administrador carga; profesional consulta/descarga. Endpoints autenticados comprueban paciente, permiso e integridad, con no-store/private. No se generan enlaces públicos temporales. Discos documents y document_uploads privados; QA usa raíces distintas bajo .runtime. El service worker sigue sin cachear datos. El visor PDF usa las capacidades del navegador y ofrece abrir/descargar como alternativa.

Adjuntar no valida autorizaciones/firmas/sesiones ni crea una factura contable. OCR, reemplazos/destrucción y proveedores externos siguen pendientes. 20 tablas del dominio más media técnica: 21 documentadas desde MySQL.

## Próximo trabajo
Registro de comprobantes ya emitidos en ARCA y presentaciones. Los adjuntos ya están implementados. Extracción documental/OCR con validación humana queda para una entrega posterior; consultar proveedor/costos/alcance antes de integrarlo. Registrar impacto previo y revisar especificación antes de implementar. No presentar paquetes instalados o esquema reservado como funciones terminadas.

## Decisiones firmes
- Este sistema particular es para una sola profesional. Agenda única entre sedes; varios usuarios de acceso no implican varias agendas. Una versión futura para varios profesionales es una extensión prevista, no activa.
- Un DNI identifica una sola ficha; el usuario confirmó que puede tener múltiples autorizaciones y cambios de obra social con histórico.
- Comprobantes emitidos externamente en ARCA y cargados al sistema.
- Planillas firmadas fuera del sistema y adjuntadas; no interpretar firmas ni tokens.
- Autorizaciones requieren validación humana. Adjuntos privados implementados; extracción automática pendiente.
- Cualquier futura factura conserva sede/cobertura/importes históricos propios.
- No inventar reglas faltantes: consultar y continuar lo independiente.
- Mantener unidad UX/UI y auditar backend y frontend en cada entrega.

## Pendientes de negocio
Base de comisión, cobros parciales, anticipos y redondeos deben acordarse antes de implementar esos módulos. El DNI ya está resuelto. La decisión estructural de CHG-0006 está aprobada y aplicada en CHG-0007. No hay consulta pendiente que bloquee continuar el relevamiento de comprobantes.

## Historial y cuidados
Git local conserva la base y entregas CHG. No existe remoto ni PR creado. HISTORIAL_CAMBIOS.md registra referencias reales. Diccionario y DER se regeneraron desde MySQL después de las migraciones incrementales; 20 entidades del dominio y la tabla técnica media.
No tocar datos principales al probar. Base destructiva exclusiva: gestion_fono_validation, con cookie/sesiones/caché separados. El QA de esta entrega se detuvo al finalizar; el servidor principal sigue activo. No borrar sesiones de uso diario ni credenciales. Espacio de disco limitado: evitar descargas grandes y archivos innecesarios.
