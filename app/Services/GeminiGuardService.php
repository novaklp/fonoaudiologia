<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class GeminiGuardService
{
    public function getCached(string $namespace, string $sha256): ?array
    {
        $minutes = (int) config('services.gemini.cache_minutes', 15);
        if ($minutes <= 0 || $sha256 === '') {
            return null;
        }

        $cached = Cache::get($this->cacheKey($namespace, $sha256));

        return is_array($cached) ? $cached : null;
    }

    public function putCached(string $namespace, string $sha256, array $payload): void
    {
        $minutes = (int) config('services.gemini.cache_minutes', 15);
        if ($minutes <= 0 || $sha256 === '') {
            return;
        }

        Cache::put($this->cacheKey($namespace, $sha256), $payload, now()->addMinutes($minutes));
    }

    /**
     * Checks per-user per-minute rate limit and global daily quota.
     * Returns null when allowed (and consumes 1 slot), or a user-friendly error message when blocked.
     */
    public function consumeQuota(?int $userId = null): ?string
    {
        $perMinute = max(0, (int) config('services.gemini.per_minute_limit', 10));
        $dailyLimit = max(0, (int) config('services.gemini.daily_limit', 50));

        if ($dailyLimit === 0 || $perMinute === 0) {
            return 'El análisis automático con IA está deshabilitado por límite de cuota configurado. Completá los datos manualmente.';
        }

        $actor = (string) ($userId ?? Auth::id() ?? request()?->ip() ?? 'cli');
        $minuteKey = 'gemini:minute:'.$actor;

        if (RateLimiter::tooManyAttempts($minuteKey, $perMinute)) {
            $seconds = RateLimiter::availableIn($minuteKey);

            return 'Demasiados análisis seguidos (máximo '.$perMinute.' por minuto). Esperá '.$seconds.' segundos o completá manualmente.';
        }

        $now = CarbonImmutable::now(config('consultorio.timezone', 'America/Argentina/Buenos_Aires'));
        $dailyKey = 'gemini:daily:'.$now->toDateString();
        $usedToday = (int) Cache::get($dailyKey, 0);

        if ($usedToday >= $dailyLimit) {
            return 'Se alcanzó el límite diario de '.$dailyLimit.' análisis automáticos con IA. Continuá cargando los datos manualmente.';
        }

        RateLimiter::hit($minuteKey, 60);
        $ttlSeconds = max(60, $now->endOfDay()->diffInSeconds($now) + 3600);
        Cache::put($dailyKey, $usedToday + 1, $ttlSeconds);

        return null;
    }

    private function cacheKey(string $namespace, string $sha256): string
    {
        $model = trim((string) config('services.gemini.model', 'gemini-3-flash-preview'));

        return 'gemini:sha256:'.$namespace.':'.$model.':'.$sha256;
    }
}
