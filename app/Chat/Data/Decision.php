<?php

namespace App\Chat\Data;

use App\Enums\DeclineCategory;

/**
 * What the user sees: an answer, a decline (with its category) or a failure.
 */
final readonly class Decision
{
    public const ANSWER = 'answer';

    public const DECLINE = 'decline';

    public const FAILURE = 'failure';

    /**
     * @param  array<string, mixed>  $guard  both layers' verdicts, for the messages.guard column
     */
    public function __construct(
        public string $show,
        public string $text,
        public ?DeclineCategory $category,
        public array $guard,
    ) {}
}
