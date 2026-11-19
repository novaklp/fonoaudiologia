# Contexto actual — 19/11/2026

## Entorno
Raíz C:\xampp\htdocs\fonoaudiologia. Laravel 12, Livewire 3, Tailwind, PHP 8.3 y MySQL 8.4 portables. Servidor local 8088, MySQL 3308. No usar el PHP 8.0 ni MariaDB 3306 de XAMPP para ejecutar esta aplicación.

## Entregas verificadas
Fase 1: acceso, roles, configuración, clínicas, obras sociales, resoluciones, usuarios, auditoría y esquema. CHG-0001: reglas permanentes y memoria estructural. CHG-0002: gestión de pacientes, búsqueda/filtros, alta/edición, baja/rehabilitación, permisos y bloqueo de ediciones desactualizadas.

CHG-0003: DNI único por paciente en servicio y base; muchas autorizaciones por paciente, cada una con cobertura y vigencia propias. Carga manual pendiente o validada por una persona, renovación como nuevo registro vinculado, filtros por período, correcciones con motivo y auditoría visible en ficha/autorización. Captura histórica de paciente/cobertura al validar; auditoría conserva contexto de cobertura incluso en borradores. Cambiar cobertura actual nunca modifica autorizaciones anteriores.

Acceso: Pacientes → Autorizaciones. Administrador crea, edita y renueva; profesional consulta. Sin eliminación física. No hay duración anual obligatoria, restricciones de solapamiento ni conversión de sesiones semanales a mensuales inventadas.

## Última entrega: CHG-0004
Horarios semanales recurrentes implementados en Pacientes → Horarios y /agenda. Una franja por día/sesión, duración explícita 30/45/60 minutos, fin calculado por servidor, sede y vigencia. Agenda única de una profesional con control global entre sedes, confirmado expresamente por el usuario en CHG-0005. La consulta queda resuelta. Una futura variante para varios profesionales reutilizará las reglas comunes, pero requiere asignación y disponibilidad por profesional; no está implementada.

Se rechazan superposiciones con pacientes distintos o el mismo paciente y se admiten turnos contiguos. Solo hay conflicto cuando las vigencias comparten una ocurrencia real del día seleccionado. Autorización opcional del mismo paciente: debe estar validada y cubrir toda la franja; máximo de sesiones semanales cuando esa unidad esté confirmada, sin convertir meses a semanas. Los cambios de autorización incompatibles con horarios se rechazan. Edición/cancelación requieren motivo y conservan auditoría; formularios desactualizados no sobrescriben. Cancelar libera toda la reserva; para finalizar desde una fecha se acorta la vigencia.

AgendaLock serializa escrituras y cambios de autorización mediante la fila interna configuraciones.agenda_mutex. No editar/eliminar esa fila ni exponerla como preferencia. Administrador gestiona; profesional consulta. La agenda no confirma asistencia, no omite feriados ni genera facturas.

## Validación más reciente
83 pruebas / 578 aserciones en SQLite y las mismas 83 / 578 en MySQL. Prueba adicional de concurrencia MySQL real: dos procesos independientes, una reserva y una auditoría; segundo rechazado por superposición. Build y vistas correctos. QA separado: altas de 30/45/60 minutos, dos sesiones semanales, superposición rechazada, contigüidad aceptada, tercera sesión rechazada, recarga, edición con motivo e historial visible. Agenda y ficha en escritorio/celular (390/390 px), consola sin errores/advertencias. Detalle en cambios/CHG-0004.md.

## Preparación en curso — CHG-0006
DocumentUploadValidator y config/documents.php preparan validación PDF/JPEG/PNG por contenido, extensión, tamaño (10 MiB), nombre y SHA-256. No tienen consumidores ni rutas activas; no hay carga, visor ni persistencia de adjuntos implementados. La propuesta concreta está en propuestas/ADJUNTOS_PRIVADOS.md. Se consultó si el usuario acepta mantener nombres oficiales solo en la tabla técnica media de MediaLibrary, por incompatibilidad con la regla de prefijos. Esperar respuesta antes de aplicar esa excepción o crear su migración. No modificar AGENTS ni inferir autorización por el paso del tiempo. Preparación verificada: 91 pruebas / 601 aserciones en ambos motores y build correcto. La validación de interfaz de la última entrega activa sigue siendo la de CHG-0004.

## Próximo trabajo
Adjuntos privados y documentos por período, relacionados con las autorizaciones; extracción documental con validación humana. Luego registro de comprobantes ya emitidos en ARCA y presentaciones. Registrar impacto previo y revisar especificación antes de implementar. No presentar paquetes instalados o esquema reservado como funciones terminadas.

## Decisiones firmes
- Este sistema particular es para una sola profesional. Agenda única entre sedes; varios usuarios de acceso no implican varias agendas. Una versión futura para varios profesionales es una extensión prevista, no activa.
- Un DNI identifica una sola ficha; el usuario confirmó que puede tener múltiples autorizaciones y cambios de obra social con histórico.
- Comprobantes emitidos externamente en ARCA y cargados al sistema.
- Planillas firmadas fuera del sistema y adjuntadas; no interpretar firmas ni tokens.
- Autorizaciones requieren validación humana; extracción automática y adjuntos todavía pendientes.
- Cualquier futura factura conserva sede/cobertura/importes históricos propios.
- No inventar reglas faltantes: consultar y continuar lo independiente.
- Mantener unidad UX/UI y auditar backend y frontend en cada entrega.

## Pendientes de negocio
Base de comisión, cobros parciales, anticipos y redondeos deben acordarse antes de implementar esos módulos. El DNI ya está resuelto. Para integrar los adjuntos está pendiente la decisión estructural de CHG-0006 sobre el esquema técnico de MediaLibrary.

## Historial y cuidados
Git local conserva la base y entregas CHG. No existe remoto ni PR creado. HISTORIAL_CAMBIOS.md registra referencias reales. Diccionario y DER se regeneraron desde MySQL después de las migraciones incrementales; 20 entidades.
No tocar datos principales al probar. Base destructiva exclusiva: gestion_fono_validation, con cookie/sesiones/caché separados. El QA de esta entrega se detuvo al finalizar; el servidor principal sigue activo. No borrar sesiones de uso diario ni credenciales. Espacio de disco limitado: evitar descargas grandes y archivos innecesarios.
