<?php

namespace App\Providers;

use App\Http\Middleware\EnsureActive;
use App\Models\Autorizacion;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Policies\AuthorizationPolicy;
use App\Policies\PatientPolicy;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Gate::policy(\App\Models\HorarioPaciente::class, \App\Policies\SchedulePolicy::class);
        Gate::policy(\App\Models\DocumentoPeriodo::class, \App\Policies\DocumentPolicy::class);
        Gate::policy(Paciente::class, PatientPolicy::class);
        Gate::policy(Autorizacion::class, AuthorizationPolicy::class);
        Gate::define('administrar', fn (Usuario $user) => $user->usu_activo && $user->usu_rol === 'admin');
        Paginator::useTailwind();
        Livewire::addPersistentMiddleware([EnsureActive::class]);
    }
}
