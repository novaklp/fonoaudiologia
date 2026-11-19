<?php

namespace App\Policies;

use App\Models\Paciente;
use App\Models\Usuario;

class PatientPolicy
{
    public function viewAny(Usuario $user): bool
    {
        return $user->usu_activo && in_array($user->usu_rol, ['admin', 'profesional'], true);
    }

    public function view(Usuario $user, Paciente $patient): bool
    {
        return $this->viewAny($user);
    }

    public function create(Usuario $user): bool
    {
        return $user->usu_activo && $user->usu_rol === 'admin';
    }

    public function update(Usuario $user, Paciente $patient): bool
    {
        return $this->create($user);
    }

    public function delete(Usuario $user, Paciente $patient): bool
    {
        return false;
    }
}
