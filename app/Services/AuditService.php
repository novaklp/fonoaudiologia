<?php

namespace App\Services;

use App\Models\AuditoriaLog;
use Illuminate\Support\Facades\Auth;

class AuditService
{
    public function record($model, string $action, ?array $before = null, array $context = []): void
    {
        $clean = fn ($data) => $data === null ? null : array_diff_key($data, array_flip(['usu_password', 'usu_remember_token']));
        $previous = $clean($before);
        $next = $clean($model->getAttributes());
        if ($previous !== null && isset($context['antes'])) {
            $previous['_contexto'] = $context['antes'];
        }
        if (isset($context['despues'])) {
            $next['_contexto'] = $context['despues'];
        }
        AuditoriaLog::create(['aud_usu_id' => Auth::id(), 'aud_entidad' => $model->getTable(), 'aud_entidad_id' => $model->getKey(), 'aud_accion' => $action, 'aud_valores_anteriores' => $previous, 'aud_valores_nuevos' => $next]);
    }
}
