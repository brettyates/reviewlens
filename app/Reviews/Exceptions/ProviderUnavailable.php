<?php

namespace App\Reviews\Exceptions;

use RuntimeException;

/**
 * The provider could not be reached or kept failing after retries. The message is short
 * and safe to store on the ingestion and show to the user.
 */
class ProviderUnavailable extends RuntimeException {}
