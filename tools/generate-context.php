<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Reads only schema metadata. No business rows or credentials are exported.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$domain = ['usuarios', 'configuraciones', 'clinicas', 'obras_sociales', 'pacientes', 'resoluciones_arancelarias', 'facturas', 'presentaciones', 'cobros_bancarios', 'cobro_imputaciones', 'recibos_cobro', 'recibos_eventos', 'liquidaciones_clinicas', 'comisiones_detalle', 'notificaciones_sistema', 'auditoria_logs', 'ia_conversaciones', 'ia_mensajes', 'autorizaciones', 'documentos_periodo', 'horarios_paciente', 'agenda_eventos', 'media'];
$md = "# Base de datos — esquema real\n\nGenerado el ".now(config('consultorio.timezone'))->format('d/m/Y H:i').' (America/Buenos_Aires) mediante tools/generate-context.php. Solo metadatos: no contiene registros ni secretos.'."\n\nMotor comprobado: MySQL ".DB::selectOne('SELECT VERSION() AS version')->version.". No confundir una tabla disponible con una funcionalidad implementada.\n\n";
$escape = fn ($value) => str_replace(['|', "\n", "\r"], [' / ', ' ', ' '], (string) $value);
$diagram = "erDiagram\n";
foreach ($domain as $table) {
    $columns = Schema::getColumns($table);
    $indexes = Schema::getIndexes($table);
    $foreignKeys = Schema::getForeignKeys($table);
    $md .= '## '.$table."\n\n| Columna | Tipo | Nulo | Default | Generada |\n|---|---|---|---|---|\n";
    foreach ($columns as $column) {
        $md .= '| '.$column['name'].' | '.$escape($column['type']).' | '.($column['nullable'] ? 'Sí' : 'No').' | '.$escape($column['default'] ?? '—').' | '.(! empty($column['generation']) ? 'Sí' : 'No')." |\n";
    }
    $md .= "\nÍndices:\n\n";
    foreach ($indexes as $index) {
        $md .= '- '.$index['name'].' ('.implode(', ', $index['columns']).')'.($index['primary'] ? ' — PRIMARY' : ($index['unique'] ? ' — UNIQUE' : ''))."\n";
    }
    $md .= "\nRelaciones físicas:\n\n";
    if (! $foreignKeys) {
        $md .= "- Sin FK salientes.\n";
    }
    foreach ($foreignKeys as $fk) {
        $md .= '- '.implode(', ', $fk['columns']).' → '.$fk['foreign_table'].'('.implode(', ', $fk['foreign_columns']).'); ON DELETE '.$fk['on_delete'].'; ON UPDATE '.$fk['on_update'].".\n";
    }
    $md .= "\n";
    $pk = [];
    $foreignColumns = [];
    foreach ($indexes as $index) {
        if ($index['primary']) {
            $pk = $index['columns'];
        }
    }
    foreach ($foreignKeys as $fk) {
        $foreignColumns = array_merge($foreignColumns, $fk['columns']);
    }
    $diagram .= '    '.$table." {\n";
    foreach ($columns as $column) {
        $name = $column['name'];
        if (! in_array($name, $pk) && ! in_array($name, $foreignColumns) && ! preg_match('/_(codigo|nombre|dni|estado|tipo|periodo|importe_bruto|monto_pagado|porcentaje_comision)$/', $name)) {
            continue;
        }$type = preg_replace('/[^A-Za-z0-9_]/', '_', $column['type_name']);
        $tag = in_array($name, $pk) ? ' PK' : (in_array($name, $foreignColumns) ? ' FK' : '');
        $diagram .= '        '.$type.' '.$name.$tag."\n";
    }
    $diagram .= "    }\n";
    foreach ($foreignKeys as $fk) {
        $nullable = false;
        foreach ($columns as $column) {
            if (in_array($column['name'], $fk['columns'])) {
                $nullable = $column['nullable'];
            }
        }$diagram .= '    '.$fk['foreign_table'].' '.($nullable ? '|o' : '||').'--o{ '.$table.' : "'.implode('_', $fk['columns']).'"'."\n";
    }
}
$md .= "## Infraestructura Laravel\n\nLa tabla media corresponde a infraestructura de MediaLibrary y conserva sus nombres oficiales por excepción aprobada en CHG-0007. Su vínculo model_type/model_id es polimórfico y no una FK física a todas las entidades; los servicios validan el dueño. La tabla migrations mantiene el registro interno del framework. Su convención no representa una entidad clínica o contable. No hay tablas de sesión/caché/colas en la base: se usan archivos locales y ejecución sincrónica.\n\n## Integridad adicional\n\nAuditoría: triggers aud_no_update y aud_no_delete bloquean UPDATE/DELETE. comisiones_detalle usa columnas generadas para restringir únicamente comisiones normales. Las referencias genéricas de auditoría y notificaciones no son FK a todas las tablas: su consistencia requiere los servicios de dominio.\n";
$base = base_path('docs');
$fence = str_repeat(chr(96), 3);
file_put_contents($base.'/BASE_DE_DATOS.md', $md);
file_put_contents($base.'/DER.mmd', $diagram);
file_put_contents($base.'/DER.md', "# DER — relaciones físicas\n\nGenerado desde el esquema real. Incluye PK, FK y atributos clave; BASE_DE_DATOS.md detalla todas las columnas e índices. Una relación no implica un módulo implementado.\n\n".$fence.'mermaid'."\n".$diagram.$fence."\n\nUsuarios, pacientes y cobros con relaciones opcionales se representan con cardinalidad cero o uno donde la FK admite NULL. Las referencias genéricas de auditoría/notificaciones y model_type/model_id de media no se dibujan como FK físicas.\n");
echo 'Documentadas '.count($domain).' tablas (incluida media técnica) desde metadatos de MySQL.'.PHP_EOL;
