<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function mount(): void
    {
        if (app()->isLocal() && ! app()->runningUnitTests()) {
            $email = (string) config('consultorio.dev_login_email', '');
            $password = (string) config('consultorio.dev_login_password', '');
            if ($email !== '' && $password !== '') {
                $this->email = $email;
                $this->password = $password;
            }
        }
    }

    public function login()
    {
        $this->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'login:'.mb_strtolower($this->email).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Demasiados intentos. Probá nuevamente en '.RateLimiter::availableIn($key).' segundos.']);
        }

        if (! Auth::attempt(['usu_email' => mb_strtolower($this->email), 'password' => $this->password, 'usu_activo' => true], $this->remember)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'El correo o la contraseña no son correctos.']);
        } RateLimiter::clear($key);
        Session::regenerate();

        return redirect()->intended('/inicio');
    }

    public function render()
    {
        return view('livewire.login')->layout('components.layouts.guest');
    }
}
