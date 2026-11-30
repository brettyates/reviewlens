<?php

namespace App\Enums;

enum ThemesStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::Running;
    }

    /**
     * Whether the subject's current themes reflect its reviews.
     */
    public function isDone(): bool
    {
        return $this === self::Succeeded || $this === self::Skipped;
    }
}
