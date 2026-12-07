<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class SchoolApplication extends Model
{
    public const LABELS = ['pending' => 'Menunggu pemeriksaan', 'accepted' => 'Diterima', 'declined' => 'Tidak diterima'];

    protected $fillable = ['name', 'previous_school', 'email'];
    protected $hidden = ['code_hash', 'email'];

    protected function casts(): array
    {
        return ['email' => 'encrypted', 'reviewed_at' => 'datetime'];
    }

    public static function codeHash(string $code): string
    {
        return hash('sha256', strtoupper(str_replace('-', '', trim($code))));
    }
}