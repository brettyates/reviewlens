<?php

namespace App\Enums;

/**
 * What a subject is. Only `App` is used today; the others are reserved for later providers.
 */
enum SubjectKind: string
{
    case App = 'app';
    case Product = 'product';
    case Place = 'place';
    case Business = 'business';
}
