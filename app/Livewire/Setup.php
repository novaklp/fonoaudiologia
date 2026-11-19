<?php

namespace App\Livewire;

use App\Models\Usuario;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

class Setup extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount()
    {
        $this->checkAccess();
    }

    private function checkAccess(): void
    {
        abort_unless(in_array(request()->ip(), ['127.0.0.1', '::1']), 403);
        abort_if(Usuario::exists(), 404);
    }

    public function save()
    {
        $this->checkAccess();
        $this->validate(['name' => 'required|string|max:150', 'email' => 'required|email|max:255', 'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()]]);
        $user = Cache::lock('first-admin', 15)->block(5, function () {
            $this->checkAccess();

            return DB::transaction(function () {
                $user = Usuario::create(['usu_nombre' => $this->name, 'usu_email' => mb_strtolower($this->email), 'usu_password' => $this->password, 'usu_rol' => 'admin', 'usu_activo' => true]);
                app(AuditService::class)->record($user, 'alta_inicial');

                return $user;
            });
        });
        Auth::login($user);
        Session::regenerate();

        return redirect('/inicio');
    }

    public function render()
    {
        return view('livewire.setup')->layout('components.layouts.guest');
    }
}
