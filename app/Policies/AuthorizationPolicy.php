<?php

namespace App\Policies;

use App\Models\Autorizacion;
use App\Models\Usuario;

class AuthorizationPolicy
{
    public function viewAny(Usuario $user): bool
    {
        return $user->usu_activo && in_array($user->usu_rol, ['admin', 'profesional'], true);
    }

    public function view(Usuario $user, Autorizacion $authorization): bool
    {
        return $this->viewAny($user);
    }

    public function create(Usuario $user): bool
    {
        return $user->usu_activo && $user->usu_rol === 'admin';
    }

    public function update(Usuario $user, Autorizacion $authorization): bool
    {
        return $this->create($user);
    }

    public function delete(Usuario $user, Autorizacion $authorization): bool
    {
        return false;
    }
}
