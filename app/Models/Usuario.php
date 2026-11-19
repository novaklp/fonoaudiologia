<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User;

class Usuario extends User
{
    protected $table = 'usuarios';

    protected $primaryKey = 'usu_id';

    const CREATED_AT = 'usu_created_at';

    const UPDATED_AT = 'usu_updated_at';

    protected $guarded = ['usu_id'];

    protected function casts(): array
    {
        return ['usu_activo' => 'boolean', 'usu_password' => 'hashed'];
    }

    protected $hidden = ['usu_password', 'usu_remember_token'];

    public function getAuthPasswordName()
    {
        return 'usu_password';
    }

    public function getRememberTokenName()
    {
        return 'usu_remember_token';
    }

    public function getEmailForPasswordReset()
    {
        return $this->usu_email;
    }
}
