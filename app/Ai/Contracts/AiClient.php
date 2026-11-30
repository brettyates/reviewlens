<?php

namespace App\Ai\Contracts;

use App\Ai\Data\AiRequest;
use App\Ai\Data\AiResult;
use App\Ai\Exceptions\AiCallFailed;

/**
 * Sends one Claude request. The app binds AiCallRecorder; tests bind a fake.
 */
interface AiClient
{
    /**
     * Returns an ok or refused result.
     *
     * @throws AiCallFailed when the API errors, the reply is cut off, or its JSON is unusable
     */
    public function send(AiRequest $request): AiResult;
}
