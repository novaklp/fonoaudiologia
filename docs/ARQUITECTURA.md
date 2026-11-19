# Estructura del sistema

## Alcance de ejecución
Aplicación monolítica Laravel con Livewire. El navegador envía formularios y acciones a Laravel; las autorizaciones y validaciones se ejecutan en servidor. Los servicios realizan mutaciones dentro de DB::transaction; el mismo commit guarda datos y auditoría. Eloquent accede a MySQL por PDO. No hay backend separado ni API pública habilitada.

```mermaid
flowchart LR
    Usuario[Administrador o profesional] --> Navegador[Interfaz Blade / Livewire / Alpine]
    Navegador --> Rutas[Rutas y sesión]
    Rutas --> Acceso[Autenticación / cuenta activa / Gate y Policies]
    Acceso --> Componentes[Componentes Livewire y validación]
    Componentes --> Servicios[Servicios de dominio]
    Servicios --> Transaccion[Transacción de datos y auditoría]
    Transaccion --> Modelos[Modelos Eloquent]
    Modelos --> Base[(MySQL propio)]
    Componentes --> Vistas[Vistas con layout y estilos compartidos]
    Vistas --> Navegador
```

## Directorios y responsabilidades
| Ruta | Responsabilidad |
|---|---|
| routes/web.php | Entradas autenticadas, nombres y middleware |
| app/Livewire | Estado de pantalla, entradas validadas, acciones y render |
| app/Policies y AppServiceProvider | Permisos por acción y rol |
| app/Services | Reglas de dominio, bloqueo, transacciones y auditoría |
| app/Models | Tablas, claves prefijadas, casts y relaciones |
| database/migrations | Evolución versionada del esquema |
| database/seeders | Solo datos iniciales confirmados; nunca datos personales reales |
| resources/views/components/layouts | Estructura visual única de la aplicación y acceso |
| resources/views/components | Elementos reutilizables de formularios y presentación |
| resources/css/app.css | Tokens, componentes visuales y comportamiento adaptable |
| tests/Feature | Circuitos funcionales, autorizaciones y restricciones de datos |
| docs | Memoria, arquitectura, relaciones, impacto y resultados de verificación |
| .runtime | PHP, Composer, MySQL, secretos locales y herramientas; privado e ignorado por Git |

## Estado de los módulos
Implementados y verificados: base, autenticación, configuración y catálogos. Pacientes implementados en CHG-0002. CHG-0003 incorpora DNI único, autorizaciones manuales con validación, renovaciones e historial visible. CHG-0004 incorpora horarios recurrentes por paciente y agenda semanal. Esquema reservado, flujos pendientes: adjuntos/documentos y OCR, facturas/NC y presentaciones, cobros, recibos, comisiones, notificaciones y reportes. IA se reserva para el final.

## Dependencias e invariantes
- Sede y obra social deben existir antes de asignar un paciente. La interfaz muestra opciones reales y el servidor valida FK.
- La ficha del paciente es contexto actual. Las autorizaciones validadas guardan contexto propio y las futuras facturas deberán hacerlo también y no deben actualizarse en cascada por cambios de la ficha.
- Cambiar un porcentaje de clínica no debe recalcular liquidaciones ya confirmadas. La implementación contable debe conservar las bases históricas antes de habilitarla.
- El rol profesional no adquiere permisos contables/configuración por poder consultar pacientes. Cada mutación requiere permiso explícito del servidor.
- La auditoría no sustituye al historial documental; ambos se preservan por separado.
- Las vistas pendientes no representan funciones implementadas.

## Entorno y verificación
PHP y MySQL portables no modifican XAMPP. La aplicación principal usa gestion_fono. Las pruebas usan SQLite en memoria y gestion_fono_validation. El servidor QA debe separar sus cookies/sesiones/caché para que las pruebas no invaliden sesiones reales. PWA con red obligatoria; no almacena historias ni documentos sin conexión.



## Entradas canónicas y archivos de scaffolding
La autenticación activa está en routes/web.php, app/Livewire/Login.php y Setup.php; las vistas activas usan resources/views/components/layouts. routes/auth.php y los formularios estándar de Breeze en livewire/pages/auth y profile permanecen como scaffolding sin rutas incluidas; no confundirlos con el circuito activo ni habilitar registro público por incorporarlos accidentalmente.

## Autorizaciones e historia
PatientAuthorizations utiliza AuthorizationService y AuthorizationPolicy. Cada paciente tiene múltiples autorizaciones; aut_renueva_id enlaza una renovación con su antecedente. Datos cargados y confirmados se separan. La validación captura paciente, DNI, cobertura y afiliado; las correcciones auditadas exigen motivo. HistoryPresenter y audit-timeline muestran cambios de ficha/autorización con fecha y actor. La cobertura actual de la ficha no se propaga a autorizaciones anteriores. El servicio usa bloqueo y huella de versión para evitar sobrescrituras desde formularios desactualizados.

## Agenda y concurrencia
ScheduleDirectory ofrece la agenda por semana y las franjas de un paciente usando ScheduleService/SchedulePolicy. WeeklyScheduleRules calcula coincidencias reales de días dentro de vigencias y máximos por semana ISO sin conversión mensual. AgendaLock bloquea una fila interna estable antes de validar y escribir, incluso cuando la consulta de conflictos está vacía. AuthorizationService adquiere el mismo bloqueo antes del paciente y verifica que cambios de vigencia/validación/frecuencia no invaliden horarios vinculados. Toda escritura guarda auditoría en la misma transacción.

El alcance implementado es una agenda única entre sedes para una sola profesional, confirmado por el usuario en CHG-0005. Horas civiles de Buenos Aires y duraciones enteras. Edición conserva versiones en auditoría, cancelación libera la reserva completa y el cierre por fecha conserva la franja anterior al reducir su vigencia. No hay turnos excepcionales ni asistencias automáticas.

## Reutilización futura con varios profesionales
Las reglas de vigencias, intervalos, duración, frecuencia y auditoría están separadas de la pantalla en servicios reutilizables. La variante futura deberá asociar cada franja a un profesional, comprobar su disponibilidad y evitar que el mismo paciente tenga turnos simultáneos entre agendas. La pertenencia de usuarios, permisos, sedes y recursos compartidos deberá definirse para esa variante; no se deduce de los roles de acceso actuales. Esta extensión no está implementada ni requiere cambiar el esquema del sistema individual ahora.

## Preparación de adjuntos — todavía sin integración
DocumentUploadValidator inspecciona archivos y devuelve metadatos sin escribir en disco/base ni modificar auditoría. config/documents.php define tipos y límite técnico coherente con MediaLibrary. Ninguna ruta utiliza aún esta preparación. Antes de activar la carga debe resolverse la consulta de nombres de la tabla media y completarse la propuesta de propuestas/ADJUNTOS_PRIVADOS.md. No equivale a un módulo documental terminado.
