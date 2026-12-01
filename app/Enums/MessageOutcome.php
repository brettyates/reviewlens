<?php

namespace App\Enums;

enum MessageOutcome: string
{
    case Answered = 'answered';
    case Declined = 'declined';
}
