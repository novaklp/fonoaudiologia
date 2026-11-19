<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AgendaLock
{
    public static function acquire(): void
    {
        // Stable existing row: protects even when no appointments match the query.
        $row = DB::table('configuraciones')->where('cfg_clave', 'agenda_mutex')->lockForUpdate()->first();
        if (! $row) {
            throw new \RuntimeException('Falta el bloqueo de agenda. Verificá las migraciones antes de guardar.');
        }
    }
}
