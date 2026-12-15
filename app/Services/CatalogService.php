<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CatalogService
{
    public function save(string $kind, ?int $id, array $data)
    {
        Gate::authorize('administrar');
        $d = config('catalogs.'.$kind);
        abort_unless($d, 404);
        $class = 'App\\Models\\'.$d['model'];

        return DB::transaction(function () use ($class, $d, $data, $id, $kind) {
            $row = $id ? $class::lockForUpdate()->findOrFail($id) : new $class;
            $before = $id ? $row->getAttributes() : null;
            $values = [];
            foreach ($d['fields'] as $key => $field) {
                if (! array_key_exists($key, $data)) {
                    continue;
                }

                if ($key === 'password' && empty($data[$key])) {
                    continue;
                }

                $values[$d['prefix'].'_'.$key] = $data[$key] === '' ? null : $data[$key];
            }

            if ($kind === 'usuarios') {
                $admins = Usuario::where('usu_rol', 'admin')->where('usu_activo', true)->lockForUpdate()->get();
                if ($id && $admins->contains('usu_id', $id) && $admins->count() === 1 && ($data['rol'] !== 'admin' || ! $data['activo'])) {
                    throw ValidationException::withMessages(['form.rol' => 'Debe existir al menos un administrador activo.']);
                }

                if (Usuario::where('usu_email', mb_strtolower($data['email']))->when($id, fn ($q) => $q->where('usu_id', '!=', $id))->exists()) {
                    throw ValidationException::withMessages(['form.email' => 'Este correo ya está registrado.']);
                }

                $values['usu_email'] = mb_strtolower($values['usu_email']);
            }

            if (in_array($kind, ['clinicas', 'obras-sociales'])) {
                if ($class::where($d['prefix'].'_nombre', $data['nombre'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                    throw ValidationException::withMessages(['form.nombre' => 'Este nombre ya está registrado.']);
                }
            }

            if ($kind === 'obras-sociales') {
                if (! empty($values['os_cuit'])) {
                    $values['os_cuit'] = preg_replace('/[.\-\s]/', '', trim((string) $values['os_cuit']));
                    Validator::make(['form' => ['cuit' => $values['os_cuit']]], ['form.cuit' => 'digits:11'], [], ['form.cuit' => 'CUIT'])->validate();
                    if ($class::where('os_cuit', $values['os_cuit'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                        throw ValidationException::withMessages(['form.cuit' => 'Este CUIT ya está registrado en otra obra social.']);
                    }
                }
                if ($data['requiere_recibo'] && empty($data['plazo_recibo_horas'])) {
                    throw ValidationException::withMessages(['form.plazo_recibo_horas' => 'Indicá el plazo del recibo.']);
                }
            }

            if ($kind === 'resoluciones' && $class::where('res_codigo', $data['codigo'])->where('res_anio', $data['anio'])->where('res_mes', $data['mes'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                throw ValidationException::withMessages(['form.codigo' => 'Ya existe esta resolución para el período indicado.']);
            }

            $row->fill($values);
            if ($kind === 'obras-sociales') {
                $delivery = ['presentacion_canal' => $row->os_presentacion_canal, 'recibo_canal' => $row->os_recibo_canal, 'recibo_destino' => $row->os_recibo_destino, 'recibo_instrucciones' => $row->os_recibo_instrucciones];
                Validator::make(['form' => $delivery], ['form.presentacion_canal' => 'nullable|in:portal,email,whatsapp,otro', 'form.recibo_canal' => 'nullable|in:portal,email', 'form.recibo_destino' => 'nullable|string|max:255', 'form.recibo_instrucciones' => 'nullable|string|max:5000'])->validate();
                if ($delivery['recibo_destino'] !== null && $delivery['recibo_destino'] !== '') {
                    if (! $delivery['recibo_canal']) {
                        throw ValidationException::withMessages(['form.recibo_canal' => 'Seleccioná el canal correspondiente al destino del recibo.']);
                    }
                    Validator::make(['form' => $delivery], ['form.recibo_destino' => $delivery['recibo_canal'] === 'email' ? 'email|max:255' : 'url:http,https|max:255'])->validate();
                }
            }
            $row->save();
            app(AuditService::class)->record($row, $id ? 'edicion' : 'alta', $before);

            return $row;
        });
    }
}
