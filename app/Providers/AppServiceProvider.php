<?php

namespace App\Providers;

use App\Http\Middleware\EnsureActive;
use App\Models\Autorizacion;
use App\Models\CobroBancario;
use App\Models\DocumentoPeriodo;
use App\Models\Factura;
use App\Models\HorarioPaciente;
use App\Models\LiquidacionClinica;
use App\Models\Paciente;
use App\Models\ReciboCobro;
use App\Models\Usuario;
use App\Policies\AuthorizationPolicy;
use App\Policies\CollectionPolicy;
use App\Policies\CommissionPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\PatientPolicy;
use App\Policies\ReceiptPolicy;
use App\Policies\SchedulePolicy;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Gate::policy(LiquidacionClinica::class, CommissionPolicy::class);
        Gate::policy(ReciboCobro::class, ReceiptPolicy::class);
        Gate::policy(CobroBancario::class, CollectionPolicy::class);
        Gate::policy(HorarioPaciente::class, SchedulePolicy::class);
        Gate::policy(DocumentoPeriodo::class, DocumentPolicy::class);
        Gate::policy(Factura::class, InvoicePolicy::class);
        Gate::policy(Paciente::class, PatientPolicy::class);
        Gate::policy(Autorizacion::class, AuthorizationPolicy::class);
        Gate::define('administrar', fn (Usuario $user) => $user->usu_activo && $user->usu_rol === 'admin');
        Paginator::useBootstrapFive();
        Livewire::addPersistentMiddleware([EnsureActive::class]);
    }
}
