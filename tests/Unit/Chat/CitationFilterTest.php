<?php

use App\Chat\CitationFilter;

it('keeps valid citations and strips unknown ones from the list and the text', function () {
    $result = CitationFilter::apply('Ads dominate the feed [R1] [R999]. Bans too [R2][R50].', [1, 2, 999, 7], [1, 2, 3]);

    expect($result['ids'])->toBe([1, 2])
        ->and($result['text'])->toBe('Ads dominate the feed [R1]. Bans too [R2].');
});

it('splits grouped markers so each is checked', function () {
    $result = CitationFilter::apply('Crashes after the update [R3, R42, R4].', [], [3, 4]);

    expect($result['ids'])->toBe([3, 4])
        ->and($result['text'])->toBe('Crashes after the update [R3] [R4].');
});

it('adds a note when no valid citation is left', function () {
    $result = CitationFilter::apply('Everyone loves it [R404].', [404], [1, 2]);

    expect($result['ids'])->toBe([])
        ->and($result['text'])->toBe("Everyone loves it.\n\n".CitationFilter::NO_CITATIONS_NOTE);
});

it('keeps listed IDs that are valid even without an inline marker', function () {
    $result = CitationFilter::apply('Most reviews mention ads.', [5, 6], [5]);

    expect($result['ids'])->toBe([5])
        ->and($result['text'])->toBe('Most reviews mention ads.');
});

it('leaves text untouched when every citation is valid', function () {
    $text = "- Ads : common [R1]\n- Bans [R2]";

    expect(CitationFilter::apply($text, [1, 2], [1, 2])['text'])->toBe($text);
});
