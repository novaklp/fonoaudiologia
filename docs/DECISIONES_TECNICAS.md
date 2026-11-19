# Decisiones de implementación — 19/11/2026

- El usuario autorizó migrar a Laravel con soporte. Se usa Laravel 12 por compatibilidad de los paquetes solicitados, con soporte de seguridad hasta febrero de 2027. Planificar actualización antes del fin del soporte. Laravel 13 no resolvió las dependencias originales de Tinker. No se desactivó el bloqueo de avisos de seguridad de Composer.
- PHP 8.3 y MySQL 8.4 LTS son portables y exclusivos del proyecto. XAMPP permanece sin modificaciones.
- Facturación inicial: registro de comprobantes ya emitidos en ARCA, confirmado por el usuario.
- Se preserva la especificación original en docs/ESPECIFICACION_ORIGINAL.txt.
- El ZIP anterior no está disponible localmente: se construye una nueva base bajo la instrucción de avanzar del usuario.
- No hay usuarios ni contraseñas predeterminadas: el primer administrador se crea desde una pantalla accesible solo por loopback.
- No se inventan CUIT, correos, portales ni aranceles. Clínicas y porcentajes se inicializan con lo expresamente indicado.
- La clave del comprobante es compuesta por tipo, punto de venta y número; fac_numero por sí solo no identifica de manera única comprobantes de distinto tipo o punto de venta.
- Se añaden autorizaciones y documentos_periodo para el historial solicitado. Se reserva el esquema; la extracción documental no está implementada.
- Las tablas de IA reservan estructura mínima, sin proveedor ni credenciales.
- Respaldo destino es configuración: no representa una integración implementada con S3 o Drive.
- Los módulos posteriores figuran pendientes hasta completar y probar sus reglas; no muestran datos ficticios.


- CHG-0002: timestamps de Laravel almacenados en UTC; fechas/horas de presentación y calendario de bajas se muestran/validan con America/Argentina/Buenos_Aires. No se reinterpretan timestamps históricos.
- CHG-0002: permisos iniciales de pacientes conservadores: administrador crea/edita; profesional consulta. No se conceden permisos de escritura por mera presencia de botones.
