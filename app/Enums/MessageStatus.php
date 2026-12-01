<?php

namespace App\Enums;

enum MessageStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Failed = 'failed';
}
