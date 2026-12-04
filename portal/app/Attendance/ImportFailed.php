<?php

declare(strict_types=1);

namespace App\Attendance;

use RuntimeException;

final class ImportFailed extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct($errors[0] ?? 'Impor gagal.');
    }
}
