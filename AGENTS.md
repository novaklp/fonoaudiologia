# Reglas permanentes de Gestión Fono

Estas reglas fueron solicitadas por el usuario el 19/11/2026. Son obligatorias para todo desarrollo e implementación. Solo el usuario puede autorizar su modificación o excepción. Leer este archivo y docs/CONTEXTO_ACTUAL.md al retomar el proyecto.

## Antes de implementar
1. Leer el módulo y sus dependencias: rutas, permisos, componentes, servicios, modelos, migraciones y pruebas existentes. No programar a partir de una pantalla aislada.
2. Registrar el impacto ANTES del cambio en docs/cambios/CHG-XXXX.md: problema, alcance, relaciones afectadas, invariantes, riesgos concretos, validación y reversión. Distinguir lo implementado de lo previsto.
3. Consultar las dudas de negocio con el usuario. No inventar importes, reglas contables, datos fiscales, aranceles, permisos ni integraciones. Avanzar con trabajo independiente mientras llega una respuesta.
4. Revisar docs/ARQUITECTURA.md, docs/ENTIDADES.md, docs/BASE_DE_DATOS.md, docs/DER.md y docs/DECISIONES_TECNICAS.md. Regenerar documentación estructural tras cambios de esquema.

## Durante la implementación
5. Completar el flujo en frontend y backend: acceso, autorización por acción, validación del servidor, persistencia, respuestas, estados vacíos/errores/carga y navegación. No presentar datos o botones ficticios como funcionalidad terminada.
6. Conservar la unidad UX/UI. Reutilizar components/layouts/app, layouts/guest, componentes de formulario, clases y tokens de resources/css/app.css. Mismos colores, tipografía, espaciados, botones, tablas/tarjetas móviles, errores y diálogos. No crear otra estética por módulo.
7. Mutaciones de dominio en servicios transaccionales con auditoría atómica. Componentes Livewire delgados. Un error no debe dejar cambios parciales ni auditoría falsa.
8. Respetar claves foráneas, prefijos, estados e historia. No borrar registros clínicos/contables referenciados ni cambiar retroactivamente el contexto de documentos existentes. Migraciones incrementales después de la entrega inicial; nunca reescribir migraciones ya aplicadas.
9. Importes y porcentajes exactos en DECIMAL y cadenas decimales. Nunca calcular dinero con float/double. Definir y probar explícitamente cualquier redondeo antes de usarlo.
10. Autorización en servidor y en cada acción. No confiar en controles ocultos, IDs o campos enviados por el navegador. Bloquear campos Livewire que identifican el recurso; validar relaciones y estados.
11. Secretos, datos personales, adjuntos y respaldos fuera de Git y fuera del acceso público. No imprimir contraseñas ni usar credenciales/datos reales en pruebas. No cachear pantallas clínicas/contables para uso sin conexión.
12. No alterar otros proyectos ni los servicios originales de XAMPP. Runtime y bases de este proyecto están aislados. No Docker/Sail.

## Después de implementar: auditoría obligatoria
13. Revisar el diff completo contra el análisis de impacto. Auditar backend, frontend, permisos, relaciones, estados, concurrencia relevante, errores y navegación; corregir los hallazgos antes de marcar el cambio terminado.
14. Ejecutar pruebas significativas del cambio y regresión de los circuitos afectados. Usar SQLite en memoria y MySQL real cuando cambien validaciones, relaciones, restricciones o transacciones. La base destructiva de pruebas es exclusivamente gestion_fono_validation.
15. Verificar en navegador el circuito real de principio a fin, escritorio y celular. Comprobar persistencia tras recargar, errores de validación, consola, permisos y ausencia de desbordes. Usar cuentas ficticias en una instancia y sesiones aisladas.
16. Compilar frontend. Repetir los checks fallidos tras corregirlos. No afirmar ausencia absoluta de bugs: informar evidencia, resultados y límites reales.
17. Actualizar docs/CONTEXTO_ACTUAL.md, estructura y relaciones cuando corresponda, docs/HISTORIAL_CAMBIOS.md y el registro CHG con cambios, pruebas, auditoría y pendientes. El cierre no está completo sin esa actualización.
18. Conservar historial Git local de entregas verificadas. Registrar número y enlace de PR solo cuando exista realmente; no llamar PR a un commit o un cambio local. No publicar ni enviar datos a un remoto sin autorización.

## Lectura y comandos
- Web local 127.0.0.1:8088; MySQL propio 127.0.0.1:3308.
- iniciar.ps1 / detener.ps1 controlan solo este proyecto.
- .runtime/php/php.exe artisan test
- .runtime/php/php.exe vendor/bin/phpunit -c phpunit.mysql.xml
- npm run build
- .runtime/php/php.exe .runtime/composer.phar audit
- Documentación: docs/INDICE.md.

## Excepción de compatibilidad aprobada por el usuario — CHG-0007
La tabla técnica media de Spatie MediaLibrary conserva exclusivamente sus nombres oficiales de columnas, IDs y timestamps para compatibilidad con el paquete. El usuario aprobó esta excepción después de la consulta de CHG-0006. Las entidades clínicas y contables, incluida documentos_periodo, mantienen sus prefijos. No extender esta excepción a otras tablas sin nueva autorización del usuario.
