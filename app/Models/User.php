<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'employee_id',
        'department_id',
        'password',
        'is_active',
        'phone_number',
        'bank_account_number',
        'bank_account_name',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Cek apakah user berasal dari divisi Admin/Office (OFC)
     * yang berhak melihat seluruh data lintas divisi (Domestic & Exim).
     */
    public function canViewAllDivisions(): bool
    {
        $department = $this->department;

        if (! $department) {
            return false;
        }

        return $department->type === 'admin'
            || (bool) $department->is_admin_only
            || strtoupper((string) $department->code) === 'OFC';
    }
}
