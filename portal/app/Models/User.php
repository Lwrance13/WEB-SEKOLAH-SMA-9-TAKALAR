<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public const SCHOOL_DATA = 'manage-school-data';

    public function adminHomeRoute(): ?string
    {
        return match (true) {
            $this->can('manage-publications') => 'admin.publikasi.index',
            $this->can(self::SCHOOL_DATA) => 'admin.kelas.index',
            default => null,
        };
    }

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class, 'author_id');
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_operator' => 'boolean',
        ];
    }
}