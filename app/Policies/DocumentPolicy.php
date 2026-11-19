<?php

namespace App\Policies;

use App\Models\DocumentoPeriodo;
use App\Models\Usuario;

class DocumentPolicy
{
    public function viewAny(Usuario $user): bool
    {
        return $user->usu_activo && in_array($user->usu_rol, ['admin', 'profesional'], true);
    }

    public function view(Usuario $user, DocumentoPeriodo $document): bool
    {
        return $this->viewAny($user);
    }

    public function create(Usuario $user): bool
    {
        return $user->usu_activo && $user->usu_rol === 'admin';
    }

    public function update(Usuario $user, DocumentoPeriodo $document): bool
    {
        return false;
    }

    public function delete(Usuario $user, DocumentoPeriodo $document): bool
    {
        return false;
    }
}
