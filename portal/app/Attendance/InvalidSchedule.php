<?php

declare(strict_types=1);

namespace App\Attendance;

use InvalidArgumentException;

final class InvalidSchedule extends InvalidArgumentException
{
    /** @param non-empty-array<string, string> $errors Pesan per nama isian Blade. */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(reset($errors));
    }
}