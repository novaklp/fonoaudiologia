# Contexto actual — 19/11/2026

## Entorno
Raíz C:\xampp\htdocs\fonoaudiologia. Laravel 12, Livewire 3, Tailwind, PHP 8.3 y MySQL 8.4 portables. Servidor local 8088, MySQL 3308. No usar el PHP 8.0 ni MariaDB 3306 de XAMPP para ejecutar esta aplicación.

## Entrega verificada
Fase 1: acceso, roles, configuración, clínicas, obras sociales, resoluciones, usuarios, auditoría y esquema. Validación inicial: 28 pruebas / 278 aserciones en SQLite y MySQL, build y navegador. Ver VALIDACION_FASE_1.md.

## Última entrega
CHG-0001: reglas permanentes y memoria estructural. CHG-0002: núcleo de pacientes implementado y verificado: listado/búsqueda/filtros, ficha, alta/edición, baja/rehabilitación, permisos, auditoría y bloqueo de ediciones desactualizadas. Ver cambios/CHG-0002.md.

Validación final: 45 pruebas / 354 aserciones en SQLite y las mismas 45 / 354 en MySQL. Build y compilación de vistas correctos. Navegador QA: validación de formulario, alta, edición, baja, recarga, filtro y ficha móvil; sin errores/advertencias de consola, ancho 390/390 px.

## Próximo trabajo
Resolver con el usuario el alcance de fichas con un mismo DNI. Hasta entonces el servicio bloquea el caso ambiguo, sin introducir una restricción única irreversible en la base. No se afirma unicidad transaccional de DNI: falta definir e implementar su índice definitivo. Continuar luego con autorizaciones y documentos por período, previa evaluación de impacto y reglas. Permisos de pacientes: admin crea/edita, profesional consulta; ampliar escritura requiere acuerdo.

## Decisiones firmes
- Comprobantes emitidos externamente en ARCA y cargados al sistema.
- Planillas firmadas fuera del sistema y adjuntadas; no interpretar firmas ni tokens.
- Autorizaciones requieren validación humana; extracción automática todavía pendiente.
- Cualquier futura factura conserva sede/cobertura/importes históricos propios. Una modificación de la ficha actual del paciente no cambia esos documentos.
- No inventar reglas faltantes: consultar y continuar lo independiente.
- No cambiar la estética entre vistas; auditar backend y frontend en cada entrega.

## Pendientes de negocio
Alcance de unicidad del DNI consultado al usuario para el módulo de pacientes. Base de comisión, cobros parciales, anticipos y redondeos siguen pendientes antes de sus módulos.

## Historial
Git local conserva la base validada (5a906a3) y la entrega CHG-0001/CHG-0002. No existe remoto ni PR creado. HISTORIAL_CAMBIOS.md guarda identificadores CHG y referencias reales.

## Cuidados
No tocar datos principales al probar. Usar gestion_fono_validation y separar cookie, sesiones y caché del servidor QA. No borrar sesiones de uso diario. El usuario ya puede haber creado su administrador.
Espacio de disco limitado: evitar descargas grandes o archivos de pruebas innecesarios; no eliminar datos personales.


