<?php

namespace App\Chat;

use App\Chat\Data\AnalystVerdict;
use App\Chat\Data\Decision;
use App\Chat\Data\ScopeVerdict;
use App\Enums\DeclineCategory;

/**
 * Decides what the user sees from the two guard layers (spec §5, plan §0.6):
 *
 * - A clear out-of-scope from either layer declines.
 * - Haiku `unsure` defers to the answer model's in_scope.
 * - If either call errors, fail closed: a decline when the other layer declined, otherwise
 *   "Couldn't answer". An error never shows an answer.
 * - A refused answer call declines (off topic) with a template.
 */
final class GuardDecision
{
    public const FAILURE_TEXT = 'Couldn’t answer that just now. Please try again.';

    public static function decide(AnalystVerdict $analyst, ScopeVerdict $scope, string $subjectName, string $providerName): Decision
    {
        $template = fn (DeclineCategory $category): string => $category->template($subjectName, $providerName);
        $guard = fn (string $decidedBy): array => [
            'answer' => $analyst->toGuard(),
            'scope_check' => $scope->toGuard(),
            'agreed' => self::agreed($analyst, $scope),
            'decided_by' => $decidedBy,
        ];

        if ($analyst->status === AnalystVerdict::REFUSED) {
            return new Decision(Decision::DECLINE, $template(DeclineCategory::OffTopic), DeclineCategory::OffTopic, $guard('answer_model'));
        }

        if ($analyst->status === AnalystVerdict::FAILED) {
            if ($scope->verdict === ScopeVerdict::OUT_OF_SCOPE && $scope->category !== null) {
                return new Decision(Decision::DECLINE, $template($scope->category), $scope->category, $guard('scope_check'));
            }

            return new Decision(Decision::FAILURE, self::FAILURE_TEXT, null, $guard('failure'));
        }

        // The answer model gave a usable reply. A contradictory one (in scope, but with a decline
        // category or an empty answer) counts as out of scope.
        $analystOut = ! $analyst->inScope || $analyst->category !== null || $analyst->answer === '';

        if ($analystOut) {
            $category = $analyst->category ?? DeclineCategory::OffTopic;
            $wording = ! $analyst->inScope && $analyst->answer !== '' ? $analyst->answer : $template($category);

            return new Decision(Decision::DECLINE, $wording, $category, $guard('answer_model'));
        }

        if ($scope->verdict === ScopeVerdict::OUT_OF_SCOPE && $scope->category !== null) {
            return new Decision(Decision::DECLINE, $template($scope->category), $scope->category, $guard('scope_check'));
        }

        if ($scope->errored()) {
            return new Decision(Decision::FAILURE, self::FAILURE_TEXT, null, $guard('failure'));
        }

        // Haiku in_scope or unsure: the answer model's judgement stands.
        return new Decision(Decision::ANSWER, $analyst->answer, null, $guard($scope->verdict === ScopeVerdict::IN_SCOPE ? 'both' : 'answer_model'));
    }

    /**
     * Whether the two layers gave the same in/out verdict. Unsure, refusals and errors are not
     * agreement; the guard column keeps these for review and new eval cases.
     */
    private static function agreed(AnalystVerdict $analyst, ScopeVerdict $scope): bool
    {
        if ($analyst->status !== AnalystVerdict::OK) {
            return false;
        }

        $analystIn = $analyst->inScope && $analyst->category === null && $analyst->answer !== '';

        return ($analystIn && $scope->verdict === ScopeVerdict::IN_SCOPE)
            || (! $analystIn && $scope->verdict === ScopeVerdict::OUT_OF_SCOPE);
    }
}
