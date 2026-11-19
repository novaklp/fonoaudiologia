<?php

namespace App\Policies;

use App\Models\HorarioPaciente;
use App\Models\Usuario;

class SchedulePolicy
{
    public function viewAny(Usuario $user): bool
    {
        return $user->usu_activo && in_array($user->usu_rol, ['admin', 'profesional'], true);
    }

    public function view(Usuario $user, HorarioPaciente $row): bool
    {
        return $this->viewAny($user);
    }

    public function create(Usuario $user): bool
    {
        return $user->usu_activo && $user->usu_rol === 'admin';
    }

    public function update(Usuario $user, HorarioPaciente $row): bool
    {
        return $this->create($user);
    }

    public function delete(Usuario $user, HorarioPaciente $row): bool
    {
        return false;
    }
}
