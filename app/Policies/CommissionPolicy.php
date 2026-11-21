<?php

namespace App\Policies;

use App\Models\LiquidacionClinica;
use App\Models\Usuario;

class CommissionPolicy
{
    public function viewAny(Usuario $user): bool
    {
        return $user->usu_activo && in_array($user->usu_rol, ['admin', 'profesional'], true);
    }

    public function view(Usuario $user, LiquidacionClinica $settlement): bool
    {
        return $this->viewAny($user);
    }

    public function create(Usuario $user): bool
    {
        return $user->usu_activo && $user->usu_rol === 'admin';
    }

    public function attach(Usuario $user, LiquidacionClinica $settlement): bool
    {
        return $this->create($user);
    }

    public function update(Usuario $user, LiquidacionClinica $settlement): bool
    {
        return false;
    }

    public function delete(Usuario $user, LiquidacionClinica $settlement): bool
    {
        return false;
    }
}
