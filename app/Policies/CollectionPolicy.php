<?php

namespace App\Policies;

use App\Models\CobroBancario;
use App\Models\Usuario;

class CollectionPolicy
{
    public function viewAny(Usuario $user): bool
    {
        return $user->usu_activo && in_array($user->usu_rol, ['admin', 'profesional'], true);
    }

    public function view(Usuario $user, CobroBancario $invoice): bool
    {
        return $this->viewAny($user);
    }

    public function create(Usuario $user): bool
    {
        return $user->usu_activo && $user->usu_rol === 'admin';
    }

    public function update(Usuario $user, CobroBancario $invoice): bool
    {
        return false;
    }

    public function delete(Usuario $user, CobroBancario $invoice): bool
    {
        return false;
    }
}
