# Memoria del sistema — Gestión Fono

Índice maestro de la documentación técnica, estructural y de estándares profesionales.

## Reglas y contexto operativo
1. `../AGENTS.md` — reglas permanentes de trabajo, auditoría obligatoria y calidad.
2. `CONTEXTO_ACTUAL.md` — punto exacto para retomar; última entrega, verificación y pendientes vigentes.
3. `HISTORIAL_CAMBIOS.md` — entregas `CHG-XXXX`, commits locales, PR reales y resultados de validación.
4. `cambios/` — análisis de impacto previo y auditoría posterior por cada cambio (`CHG-0001` en adelante).

## Estructura, datos y relaciones
5. `ESTRUCTURA_SISTEMA.md` — mapa integral del stack, directorios, módulos capa por capa, matriz de permisos, bloqueos de concurrencia y discos privados.
6. `ARQUITECTURA.md` — flujo de ejecución, invariantes generales y evolución arquitectónica por módulo.
7. `ENTIDADES.md` — responsabilidades de dominio, invariantes, máquinas de estado y relaciones polimórficas.
8. `BASE_DE_DATOS.md` — diccionario completo del esquema real (`22` tablas, columnas, tipos, índices y FK), regenerado desde MySQL mediante `tools/generate-context.php`.
9. `DER.md` y `DER.mmd` — diagrama entidad-relación Mermaid generado desde el esquema real.

## Estándares profesionales de ingeniería y diseño
10. `ESTANDARES_BACKEND.md` — reglas obligatorias de arquitectura en capas, migraciones, dinero exacto, fechas UTC/locales, seguridad, concurrencia, auditoría atómica, adjuntos privados y pruebas.
11. `ESTANDARES_FRONTEND_Y_CRUD.md` — Design System (Tabler 1.7.5 + tokens CSS), anatomía obligatoria de cada vista CRUD, tablas/tarjetas móviles, modales, patrones avanzados y checklist de cierre.
12. `DISENO_INTERFAZ.md` — registro histórico de decisiones y evolución de la interfaz compartida.

## Decisiones y alcance
13. `DECISIONES_TECNICAS.md` — decisiones de ingeniería y negocio con sus fundamentos.
14. `REQUISITOS_Y_ESTADO.md` / `ESPECIFICACION_ORIGINAL.txt` — alcance original y definiciones confirmadas del usuario.

> El esquema preparado en `BASE_DE_DATOS.md` no acredita por sí solo que una tabla reservada sea funcional. `CONTEXTO_ACTUAL.md`, `ESTRUCTURA_SISTEMA.md` y `cambios/CHG-XXXX.md` indican qué está implementado y verificado.
