<?php

namespace App\Enums;

enum IngestionStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function isActive(): bool
    {
        return $this === self::Queued || $this === self::Running;
    }

    public function isFinished(): bool
    {
        return ! $this->isActive();
    }
}
