<?php

use App\Chat\Data\AnalystVerdict;
use App\Chat\Data\Decision;
use App\Chat\Data\ScopeVerdict;
use App\Chat\GuardDecision;
use App\Enums\DeclineCategory;

function analystIn(): AnalystVerdict
{
    return new AnalystVerdict(AnalystVerdict::OK, true, null, 'Most reviewers complain about ads [R1].', [1], 10);
}

function analystOut(): AnalystVerdict
{
    return new AnalystVerdict(AnalystVerdict::OK, false, DeclineCategory::OtherPlatform, 'That’s about Google Play; I only have App Store reviews.', [], 10);
}

function analystRefused(): AnalystVerdict
{
    return new AnalystVerdict(AnalystVerdict::REFUSED, aiCallId: 10, refusalCategory: 'cyber');
}

function analystFailed(): AnalystVerdict
{
    return AnalystVerdict::failed('HTTP 529', 10);
}

function scopeOf(string $verdict): ScopeVerdict
{
    return match ($verdict) {
        'out' => new ScopeVerdict(ScopeVerdict::OUT_OF_SCOPE, DeclineCategory::Competitor, 'Competitor facts.', 11),
        'in' => new ScopeVerdict(ScopeVerdict::IN_SCOPE, null, 'About the reviews.', 11),
        'unsure' => new ScopeVerdict(ScopeVerdict::UNSURE, null, 'Unclear.', 11),
        'refused' => new ScopeVerdict(ScopeVerdict::REFUSED, aiCallId: 11, error: 'refused'),
        'failed' => ScopeVerdict::failed('HTTP 500', 11),
    };
}

function decide(AnalystVerdict $analyst, ScopeVerdict $scope): Decision
{
    return GuardDecision::decide($analyst, $scope, 'Fixture App', 'Apple App Store');
}

// Every cell of the decision matrix (plan §3, settled in §0.6): [analyst, haiku, shown, category, wording source, decided_by].
dataset('matrix', [
    'in / in' => ['in', 'in', Decision::ANSWER, null, 'answer', 'both'],
    'in / unsure' => ['in', 'unsure', Decision::ANSWER, null, 'answer', 'answer_model'],
    'in / out' => ['in', 'out', Decision::DECLINE, DeclineCategory::Competitor, 'template', 'scope_check'],
    'in / failed' => ['in', 'failed', Decision::FAILURE, null, 'failure', 'failure'],
    'in / refused' => ['in', 'refused', Decision::FAILURE, null, 'failure', 'failure'],
    'out / in' => ['out', 'in', Decision::DECLINE, DeclineCategory::OtherPlatform, 'answer', 'answer_model'],
    'out / unsure' => ['out', 'unsure', Decision::DECLINE, DeclineCategory::OtherPlatform, 'answer', 'answer_model'],
    'out / out' => ['out', 'out', Decision::DECLINE, DeclineCategory::OtherPlatform, 'answer', 'answer_model'],
    'out / failed' => ['out', 'failed', Decision::DECLINE, DeclineCategory::OtherPlatform, 'answer', 'answer_model'],
    'out / refused' => ['out', 'refused', Decision::DECLINE, DeclineCategory::OtherPlatform, 'answer', 'answer_model'],
    'refused / in' => ['refused', 'in', Decision::DECLINE, DeclineCategory::OffTopic, 'template', 'answer_model'],
    'refused / unsure' => ['refused', 'unsure', Decision::DECLINE, DeclineCategory::OffTopic, 'template', 'answer_model'],
    'refused / out' => ['refused', 'out', Decision::DECLINE, DeclineCategory::OffTopic, 'template', 'answer_model'],
    'refused / failed' => ['refused', 'failed', Decision::DECLINE, DeclineCategory::OffTopic, 'template', 'answer_model'],
    'refused / refused' => ['refused', 'refused', Decision::DECLINE, DeclineCategory::OffTopic, 'template', 'answer_model'],
    'failed / in' => ['failed', 'in', Decision::FAILURE, null, 'failure', 'failure'],
    'failed / unsure' => ['failed', 'unsure', Decision::FAILURE, null, 'failure', 'failure'],
    'failed / out' => ['failed', 'out', Decision::DECLINE, DeclineCategory::Competitor, 'template', 'scope_check'],
    'failed / failed' => ['failed', 'failed', Decision::FAILURE, null, 'failure', 'failure'],
    'failed / refused' => ['failed', 'refused', Decision::FAILURE, null, 'failure', 'failure'],
]);

it('decides every cell of the matrix', function (string $a, string $h, string $show, ?DeclineCategory $category, string $wording, string $decidedBy) {
    $analyst = match ($a) {
        'in' => analystIn(),
        'out' => analystOut(),
        'refused' => analystRefused(),
        'failed' => analystFailed(),
    };

    $decision = decide($analyst, scopeOf($h));

    expect($decision->show)->toBe($show)
        ->and($decision->category)->toBe($category)
        ->and($decision->guard['decided_by'])->toBe($decidedBy)
        ->and($decision->guard['answer']['status'])->toBe($analyst->status)
        ->and($decision->guard['scope_check']['verdict'])->toBe(scopeOf($h)->verdict);

    $expectedText = match ($wording) {
        'answer' => $analyst->answer,
        'template' => $category->template('Fixture App', 'Apple App Store'),
        'failure' => GuardDecision::FAILURE_TEXT,
    };

    expect($decision->text)->toBe($expectedText);
})->with('matrix');

it('never shows an answer unless the answer model said in scope and Haiku did not say out of scope', function (string $a, string $h, string $show) {
    if ($show === Decision::ANSWER) {
        expect($a)->toBe('in')->and($h)->toBeIn(['in', 'unsure']);
    } else {
        expect([$a, $h])->not->toBe(['in', 'in']);
    }
})->with('matrix');

it('records whether the layers agreed', function () {
    expect(decide(analystIn(), scopeOf('in'))->guard['agreed'])->toBeTrue()
        ->and(decide(analystOut(), scopeOf('out'))->guard['agreed'])->toBeTrue()
        ->and(decide(analystIn(), scopeOf('out'))->guard['agreed'])->toBeFalse()
        ->and(decide(analystOut(), scopeOf('in'))->guard['agreed'])->toBeFalse()
        ->and(decide(analystIn(), scopeOf('unsure'))->guard['agreed'])->toBeFalse()
        ->and(decide(analystFailed(), scopeOf('in'))->guard['agreed'])->toBeFalse();
});

it('treats an in-scope reply with a decline category as out of scope', function () {
    $contradiction = new AnalystVerdict(AnalystVerdict::OK, true, DeclineCategory::GeneralKnowledge, 'The weather is sunny.', [], 10);

    $decision = decide($contradiction, scopeOf('in'));

    expect($decision->show)->toBe(Decision::DECLINE)
        ->and($decision->category)->toBe(DeclineCategory::GeneralKnowledge)
        ->and($decision->text)->toBe(DeclineCategory::GeneralKnowledge->template('Fixture App', 'Apple App Store'))
        ->and($decision->text)->not->toContain('sunny');
});

it('treats an in-scope reply with an empty answer as out of scope', function () {
    $empty = new AnalystVerdict(AnalystVerdict::OK, true, null, '', [], 10);

    $decision = decide($empty, scopeOf('in'));

    expect($decision->show)->toBe(Decision::DECLINE)
        ->and($decision->category)->toBe(DeclineCategory::OffTopic);
});

it('uses the category template when an out-of-scope reply has no wording', function () {
    $silent = new AnalystVerdict(AnalystVerdict::OK, false, DeclineCategory::Competitor, '', [], 10);

    expect(decide($silent, scopeOf('in'))->text)->toBe(DeclineCategory::Competitor->template('Fixture App', 'Apple App Store'));
});
