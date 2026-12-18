<?php

namespace App\Services;

use App\Models\CobroImputacion;
use App\Models\ReciboCobro;
use App\Models\ReciboEvento;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReceiptTrackingService
{
    public const EVENT_LABELS = ['enviado' => 'Enviado', 'confirmado' => 'Confirmado', 'reabierto' => 'Confirmación reabierta'];

    public static function version(ReciboCobro $receipt): string
    {
        $attributes = $receipt->getRawOriginal();
        ksort($attributes);
        $attributes = array_map(fn ($value) => $value === null ? null : (string) $value, $attributes);

        return hash('sha256', json_encode([$attributes, (string) $receipt->eventos()->max('rce_id')], JSON_THROW_ON_ERROR));
    }

    public function record(int $id, array $input, string $version, string $token): ReciboEvento
    {
        Gate::authorize('track', ReciboCobro::findOrFail($id));
        $input = array_intersect_key($input, array_flip(['state', 'date', 'channel', 'destination', 'notes']));
        $input = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $input);
        $data = Validator::make($input + ['token' => $token], [
            'state' => 'required|in:enviado,confirmado', 'date' => 'required|date_format:Y-m-d\TH:i',
            'channel' => 'required|in:portal,email,presencial_postal', 'destination' => 'required|string|max:255',
            'notes' => 'nullable|string|max:5000', 'token' => 'required|uuid',
        ], [], ['state' => 'situación del recibo', 'date' => 'fecha y hora', 'channel' => 'canal', 'destination' => 'destino', 'notes' => 'observaciones'])->validate();
        $destinationRule = match ($data['channel']) {
            'email' => 'email|max:255',
            'portal' => 'url:http,https|max:255',
            default => 'string|max:255',
        };
        Validator::make($data, ['destination' => $destinationRule], [], ['destination' => 'destino'])->validate();
        $at = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['date'], config('consultorio.timezone'))->utc();
        if ($at->isFuture()) {
            throw ValidationException::withMessages(['date' => 'Registrá una fecha real que no sea futura.']);
        }
        $data['notes'] = ($data['notes'] ?? '') ?: null;

        try {
            return DB::transaction(function () use ($id, $data, $version, $token, $at) {
                $receipt = ReciboCobro::lockForUpdate()->findOrFail($id);
                Gate::authorize('track', $receipt);
                $existing = ReciboEvento::where('rce_carga_id', $token)->first();
                if ($existing) {
                    if ($existing->rce_rec_id === $id && $existing->rce_usu_id === Auth::id()
                        && $existing->rce_estado === $data['state'] && $existing->rce_fecha->eq($at)
                        && $existing->rce_canal === $data['channel'] && $existing->rce_destino === $data['destination']
                        && $existing->rce_observaciones === $data['notes']) {
                        return $existing;
                    }
                    throw ValidationException::withMessages(['record' => 'La solicitud ya fue utilizada con otros datos, usuario o recibo. Abrí un nuevo registro.']);
                }
                if (! hash_equals(self::version($receipt), $version)) {
                    throw ValidationException::withMessages(['record' => 'El recibo cambió. Cerrá y abrí nuevamente su detalle para conservar el último estado.']);
                }
                $invoice = $receipt->fac;
                $bank = $receipt->cob;
                if (! $invoice || ! $bank || $invoice->fac_tipo !== 'FC' || $invoice->fac_estado !== 'cobrada'
                    || $invoice->fac_reemplazada_por_id || $invoice->fac_os_id !== $bank->cob_os_id
                    || ! CobroImputacion::where('imp_cob_id', $bank->cob_id)->where('imp_fac_id', $invoice->fac_id)->where('imp_monto_asignado', $invoice->fac_importe_bruto)->exists()) {
                    throw ValidationException::withMessages(['record' => 'El recibo requiere revisar su factura cobrada y la acreditación vinculada.']);
                }
                if ($receipt->rec_estado === 'confirmado' || ($data['state'] === 'confirmado' && ($receipt->rec_estado !== 'enviado' || ! $receipt->rec_fecha_envio))) {
                    throw ValidationException::withMessages(['state' => 'La confirmación requiere un envío registrado; un recibo confirmado conserva su estado.']);
                }
                $lastReopenId = $receipt->eventos()->where('rce_estado', 'reabierto')->max('rce_id') ?? 0;
                $last = $receipt->eventos()
                    ->whereIn('rce_estado', ['enviado', 'confirmado'])
                    ->when($lastReopenId > 0, fn ($q) => $q->where('rce_id', '>', $lastReopenId))
                    ->orderByDesc('rce_fecha')->orderByDesc('rce_id')->first();
                if (($bank->cob_acreditado_at && $at->lt($bank->cob_acreditado_at))
                    || ($last && $at->lt($last->rce_fecha)) || ($receipt->rec_fecha_envio && $at->lt($receipt->rec_fecha_envio))) {
                    throw ValidationException::withMessages(['date' => 'La fecha no puede ser anterior a la acreditación, al envío o al último evento registrado.']);
                }
                $before = $receipt->getAttributes();
                $event = ReciboEvento::create(['rce_rec_id' => $id, 'rce_usu_id' => Auth::id(), 'rce_carga_id' => $token,
                    'rce_estado' => $data['state'], 'rce_fecha' => $at, 'rce_canal' => $data['channel'], 'rce_destino' => $data['destination'], 'rce_observaciones' => $data['notes']]);
                $receipt->rec_estado = $data['state'];
                if ($data['state'] === 'enviado') {
                    $receipt->rec_fecha_envio = $at;
                }
                $receipt->save();
                app(AuditService::class)->record($receipt, 'seguimiento_recibo', $before, ['despues' => ['evento' => $event->rce_id, 'situacion' => $data['state'], 'fecha' => $at->toIso8601String(), 'canal' => $data['channel'], 'destino' => $data['destination'], 'observaciones' => $data['notes']]]);

                return $event;
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            throw ValidationException::withMessages(['record' => 'La solicitud ya fue utilizada. Revisá el detalle antes de volver a registrar.']);
        }
    }

    public function reopen(int $id, mixed $reason, mixed $confirmed, string $version, string $token): ReciboEvento
    {
        Gate::authorize('track', ReciboCobro::findOrFail($id));
        $data = Validator::make([
            'reason' => is_string($reason) ? trim($reason) : $reason,
            'confirmed' => $confirmed,
            'version' => $version,
            'token' => $token,
        ], [
            'reason' => 'required|string|min:5|max:3000',
            'confirmed' => 'accepted',
            'version' => 'required|string|size:64',
            'token' => 'required|uuid',
        ], ['confirmed.accepted' => 'Confirmá la reapertura del recibo para continuar.'], ['reason' => 'motivo'])->validate();

        try {
            return DB::transaction(function () use ($id, $data) {
                $receipt = ReciboCobro::lockForUpdate()->findOrFail($id);
                Gate::authorize('track', $receipt);
                $existing = ReciboEvento::where('rce_carga_id', $data['token'])->first();
                if ($existing) {
                    if ($existing->rce_rec_id === $id && $existing->rce_usu_id === Auth::id()
                        && $existing->rce_estado === 'reabierto' && $existing->rce_observaciones === $data['reason']) {
                        return $existing;
                    }
                    throw ValidationException::withMessages(['record' => 'La solicitud ya fue utilizada con otros datos, usuario o recibo. Abrí una nueva reapertura.']);
                }
                if (! hash_equals(self::version($receipt), $data['version'])) {
                    throw ValidationException::withMessages(['record' => 'El recibo cambió. Cerrá y abrí nuevamente su detalle para conservar el último estado.']);
                }
                $invoice = $receipt->fac;
                $bank = $receipt->cob;
                if (! $invoice || ! $bank || $invoice->fac_tipo !== 'FC' || $invoice->fac_estado !== 'cobrada'
                    || $invoice->fac_reemplazada_por_id || $invoice->fac_os_id !== $bank->cob_os_id
                    || ! CobroImputacion::where('imp_cob_id', $bank->cob_id)->where('imp_fac_id', $invoice->fac_id)->where('imp_monto_asignado', $invoice->fac_importe_bruto)->exists()) {
                    throw ValidationException::withMessages(['record' => 'El recibo requiere revisar su factura cobrada y la acreditación vinculada.']);
                }
                if ($receipt->rec_estado !== 'confirmado') {
                    throw ValidationException::withMessages(['record' => 'Solo podés reabrir un recibo que figure como confirmado.']);
                }
                $last = $receipt->eventos()->whereIn('rce_estado', ['enviado', 'confirmado'])->orderByDesc('rce_id')->first();
                $channel = $last?->rce_canal ?? ($bank->cob_contexto['recibo_canal'] ?? '');
                $channel = in_array($channel, ['portal', 'email'], true) ? $channel : 'portal';
                $destination = $last?->rce_destino ?? ($bank->cob_contexto['recibo_destino'] ?? '');
                $destination = is_string($destination) && trim($destination) !== '' ? trim($destination) : 'Reapertura administrativa';
                $at = CarbonImmutable::now('UTC')->startOfSecond();
                $before = $receipt->getAttributes();
                $event = ReciboEvento::create([
                    'rce_rec_id' => $id,
                    'rce_usu_id' => Auth::id(),
                    'rce_carga_id' => $data['token'],
                    'rce_estado' => 'reabierto',
                    'rce_fecha' => $at,
                    'rce_canal' => $channel,
                    'rce_destino' => $destination,
                    'rce_observaciones' => $data['reason'],
                ]);
                $receipt->rec_estado = $receipt->rec_fecha_envio ? 'enviado' : 'sin_solicitud';
                $receipt->save();
                app(AuditService::class)->record($receipt, 'reapertura_recibo', $before, [
                    'despues' => [
                        'evento' => $event->rce_id,
                        'situacion' => $receipt->rec_estado,
                        'motivo' => $data['reason'],
                        'fecha' => $at->toIso8601String(),
                        'canal' => $channel,
                        'destino' => $destination,
                    ],
                ]);

                return $event;
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            throw ValidationException::withMessages(['record' => 'La solicitud ya fue utilizada. Revisá el detalle antes de reabrir.']);
        }
    }
}
