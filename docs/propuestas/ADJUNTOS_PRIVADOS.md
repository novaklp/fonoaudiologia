# Propuesta de adjuntos privados — aprobada en CHG-0007

## Decisión solicitada
Conservar el esquema oficial de la tabla técnica media de Spatie MediaLibrary 11, como excepción limitada a infraestructura de ese paquete. documentos_periodo, autorizaciones y las restantes tablas del dominio conservan sus prefijos y nombres en español. No se propone renombrar columnas clínicas ni contables. Esta excepción fue aprobada por el usuario y aplicada en CHG-0007.

## Tabla técnica propuesta
Se utilizaría la migración oficial del paquete instalado, en una migración nueva: id; model_type/model_id (referencia polimórfica); uuid; collection_name; name; file_name; mime_type; disk; conversions_disk; size; manipulations; custom_properties; generated_conversions; responsive_images; order_column; created_at/updated_at. Índices: PK id, único uuid, model_type/model_id y order_column. No se copia el archivo sobre una migración ya ejecutada.

El vínculo polimórfico no es una FK física a todas las entidades. El servicio y sus pruebas deben garantizar que un archivo no pueda consultarse a través de otro paciente/documento. MediaLibrary contiene consultas con nombres de columna literales: forzar prefijos en ellas exige una adaptación amplia del paquete, que debe evaluarse si el usuario mantiene la regla sin excepción.

## Integración propuesta
- Modelo DocumentoPeriodo con MediaLibrary, un original conservado por registro y almacenamiento privado. Mantener campos doc_nombre_original, doc_sha256 y doc_ruta_privada coherentes con el archivo almacenado. Nada se publica bajo public/storage.
- Original de autorización asociado a esa autorización; la misma autorización se vincula a distintos meses sin duplicar el archivo anual. El período mensual no reemplaza la vigencia de la autorización.
- Documentos por paciente y período YYYY-MM, con los tipos ya reservados en esquema: factura, asistencia, autorización y otro. Un PDF de comprobante adjunto no crea ni valida por sí mismo una factura contable.
- Enlaces de consulta/descarga autenticados con políticas, cabeceras privadas y sin caché. PDF e imágenes en visor de escritorio/celular, con descarga del original. Sin conversiones que modifiquen el original ni OCR simulado.
- Datos y auditoría en transacción; el sistema de archivos no participa del rollback SQL, por lo que el servicio debe compensar archivos creados si falla el guardado. Probar especialmente esa situación.
- Mantener el original, autor, fecha, nombre, MIME, tamaño y huella. No habilitar borrado físico ni reemplazo destructivo. Reglas de versiones o eliminación, si se solicitan, se discutirán antes de implementarlas.

## Validación preparada independientemente
PDF, JPEG y PNG; 10 MiB, que coincide con el límite predeterminado del paquete instalado. MIME obtenido del contenido, extensión permitida, nombre de metadatos y hash calculados en servidor. Esto no certifica el contenido clínico, la firma, la integridad semántica del PDF ni la ausencia de malware.

## Fuentes comprobadas
- Código local: vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub y src/MediaCollections/MediaRepository.php.
- [Instalación oficial de MediaLibrary 11](https://spatie.be/docs/laravel-medialibrary/v11/installation-setup).
- [Extensión oficial del modelo Media](https://spatie.be/docs/laravel-medialibrary/v11/advanced-usage/using-your-own-model).

## Criterios de cierre tras resolver la consulta
Pruebas SQLite/MySQL de relaciones, permisos, carga rechazada, preservación del original, rollback de archivos y auditoría; visor y descarga; QA aislado de carga real, recarga y escritorio/celular; build; documentación estructural/DER y commit local. La verificación ejecutada y el estado final de la implementación se registran en cambios/CHG-0007.md.
