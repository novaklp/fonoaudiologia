# Contexto actual — 19/11/2026

## Entorno
Raíz C:\xampp\htdocs\fonoaudiologia. Laravel 12, Livewire 3, Tailwind, PHP 8.3 y MySQL 8.4 portables. Servidor local 8088, MySQL 3308. No usar el PHP 8.0 ni MariaDB 3306 de XAMPP para ejecutar esta aplicación.

## Entregas verificadas
Fase 1: acceso, roles, configuración, clínicas, obras sociales, resoluciones, usuarios, auditoría y esquema. CHG-0001: reglas permanentes y memoria estructural. CHG-0002: gestión de pacientes, búsqueda/filtros, alta/edición, baja/rehabilitación, permisos y bloqueo de ediciones desactualizadas.

Última entrega CHG-0003: DNI único por paciente en servicio y base; muchas autorizaciones por paciente, cada una con cobertura y vigencia propias. Carga manual pendiente o validada por una persona, renovación como nuevo registro vinculado, filtros por período, correcciones con motivo y auditoría visible en ficha/autorización. Captura histórica de paciente/cobertura al validar; auditoría conserva contexto de cobertura incluso en borradores. Cambiar cobertura actual nunca modifica autorizaciones anteriores.

Acceso: Pacientes → Autorizaciones. Administrador crea, edita y renueva; profesional consulta. Sin eliminación física. No hay duración anual obligatoria, restricciones de solapamiento ni conversión de sesiones semanales a mensuales inventadas.

## Validación más reciente
64 pruebas / 440 aserciones en SQLite y las mismas 64 / 440 en MySQL. Build y compilación de vistas correctos. QA separado: errores de validación, alta validada, recarga, cambio de cobertura/afiliado, historial antes/después, renovación 2026→2027 y filtros de período. Escritorio y celular verificados; ancho 390/390 px y consola sin errores ni advertencias. Detalle en cambios/CHG-0003.md.

## Próximo trabajo
Adjuntos privados y documentos por período, relacionados con las autorizaciones; extracción documental con validación humana. Luego registro de comprobantes ya emitidos en ARCA y presentaciones. Registrar impacto previo y revisar especificación antes de implementar. No presentar paquetes instalados o esquema reservado como funciones terminadas.

## Decisiones firmes
- Un DNI identifica una sola ficha; el usuario confirmó que puede tener múltiples autorizaciones y cambios de obra social con histórico.
- Comprobantes emitidos externamente en ARCA y cargados al sistema.
- Planillas firmadas fuera del sistema y adjuntadas; no interpretar firmas ni tokens.
- Autorizaciones requieren validación humana; extracción automática y adjuntos todavía pendientes.
- Cualquier futura factura conserva sede/cobertura/importes históricos propios.
- No inventar reglas faltantes: consultar y continuar lo independiente.
- Mantener unidad UX/UI y auditar backend y frontend en cada entrega.

## Pendientes de negocio
Base de comisión, cobros parciales, anticipos y redondeos deben acordarse antes de implementar esos módulos. El DNI ya está resuelto. No hay duda bloqueante para continuar el contexto documental.

## Historial y cuidados
Git local conserva la base y entregas CHG. No existe remoto ni PR creado. HISTORIAL_CAMBIOS.md registra referencias reales. Diccionario y DER se regeneraron desde MySQL después de las migraciones incrementales; 19 entidades.
No tocar datos principales al probar. Base destructiva exclusiva: gestion_fono_validation, con cookie/sesiones/caché separados. El QA de esta entrega se detuvo al finalizar; el servidor principal sigue activo. No borrar sesiones de uso diario ni credenciales. Espacio de disco limitado: evitar descargas grandes y archivos innecesarios.
