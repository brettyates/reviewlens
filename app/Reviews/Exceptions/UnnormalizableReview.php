<?php

namespace App\Reviews\Exceptions;

use RuntimeException;

/**
 * A raw entry missing a field every review needs (ID, rating or body). The job skips it.
 */
class UnnormalizableReview extends RuntimeException {}
