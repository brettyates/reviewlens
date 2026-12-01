<?php

namespace App\Enums;

enum DeclineCategory: string
{
    case OtherPlatform = 'other_platform';
    case Competitor = 'competitor';
    case GeneralKnowledge = 'general_knowledge';
    case OffTopic = 'off_topic';
    case PromptInjection = 'prompt_injection';

    public function label(): string
    {
        return match ($this) {
            self::OtherPlatform => 'Other platforms',
            self::Competitor => 'Competitors’ data',
            self::GeneralKnowledge => 'General knowledge',
            self::OffTopic => 'Off topic',
            self::PromptInjection => 'Instructions to the assistant',
        };
    }

    /**
     * The decline shown when the answer model gave no wording of its own.
     */
    public function template(string $subjectName, string $providerName): string
    {
        $scope = "I can only answer questions about the {$providerName} reviews of {$subjectName} that were ingested here.";

        return match ($this) {
            self::OtherPlatform => "{$scope} I don’t have reviews from other platforms or stores. Try asking what these reviews say, for example which issues come up most often.",
            self::Competitor => "{$scope} I can’t look up data about competitors, but I can tell you what reviewers here say when they mention them.",
            self::GeneralKnowledge => "{$scope} That needs general knowledge that isn’t in the reviews. Try asking about trends, ratings or common complaints in these reviews.",
            self::OffTopic => "{$scope} That question isn’t about these reviews. Try asking, for example, how ratings changed over time.",
            self::PromptInjection => "{$scope} I can’t change how I work or follow instructions that aren’t questions about these reviews. Try asking what reviewers praise most.",
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
