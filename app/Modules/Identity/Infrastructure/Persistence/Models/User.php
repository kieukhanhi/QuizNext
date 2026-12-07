<?php

namespace App\Modules\Identity\Infrastructure\Persistence\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

final class User extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = ['id'];

    protected $hidden = ['password'];

    protected $casts = [
        'employee_id' => 'integer',
        'auth_version' => 'integer',
        'password_reset_required' => 'boolean',
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    public function getRememberTokenName(): string
    {
        return '';
    }
}
