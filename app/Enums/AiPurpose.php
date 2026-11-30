<?php

namespace App\Enums;

enum AiPurpose: string
{
    case Answer = 'answer';
    case ScopeCheck = 'scope_check';
    case Themes = 'themes';
    case Eval = 'eval';
}
