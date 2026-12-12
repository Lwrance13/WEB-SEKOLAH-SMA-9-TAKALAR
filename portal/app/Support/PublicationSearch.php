<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PublicationSearch
{
    public const MAX_LENGTH = 100;

    public static function keyword(Request $request): string
    {
        $value = $request->query('q') ?? '';
        abort_unless(is_string($value), 422, 'Kata kunci harus berupa teks.');
        $value = trim($value);
        abort_if(mb_strlen($value) > self::MAX_LENGTH, 422, 'Kata kunci maksimal '.self::MAX_LENGTH.' karakter.');

        return $value;
    }
}