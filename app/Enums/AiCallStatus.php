<?php

namespace App\Enums;

enum AiCallStatus: string
{
    case Ok = 'ok';
    case Error = 'error';
    case Refused = 'refused';
}
