<?php

namespace App\Reviews\Exceptions;

use RuntimeException;

/**
 * A pasted URL no provider can use. The message is shown to the user as-is.
 */
class InvalidSubjectUrl extends RuntimeException {}
