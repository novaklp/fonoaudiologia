<?php

namespace App\Policies;

use App\Models\ReciboCobro;
use App\Models\Usuario;

class ReceiptPolicy
{
    public function track(Usuario $user, ReciboCobro $receipt): bool
    {
        return $user->usu_activo && $user->usu_rol === 'admin';
    }

    public function attach(Usuario $user, ReciboCobro $receipt): bool
    {
        return $user->usu_activo && $user->usu_rol === 'admin';
    }

    public function viewAny(Usuario $user): bool
    {
        return $user->usu_activo && in_array($user->usu_rol, ['admin', 'profesional'], true);
    }

    public function view(Usuario $user, ReciboCobro $receipt): bool
    {
        return $this->viewAny($user);
    }
}
