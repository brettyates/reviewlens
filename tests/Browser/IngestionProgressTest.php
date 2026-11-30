<?php

use App\Models\Ingestion;
use App\Models\Subject;

it('shows a failed ingestion with its error and the refresh button', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $subject = Subject::factory()->create([
        'name' => 'An Extraordinarily Long App Name That Keeps Going '.str_repeat('Unbreakable', 8),
    ]);
    $ingestion = Ingestion::factory()->for($subject)->failed(
        'The App Store returned HTTP 503 for page 7 of the review feed. Try again later. '
        .str_repeat('Averyveryverylongtokenwithoutanyspaces', 4),
    )->create();

    $page = visit(route('ingestions.show', $ingestion, false))->resize($width, $height);

    $page->assertNoSmoke()
        ->assertSee('Failed')
        ->assertVisible('[role="alert"]')
        ->assertSee('Pages fetched')
        ->assertVisible('button[type="submit"]')
        ->assertSee('Refresh reviews');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "ingestion-failed-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('shows a running ingestion without a refresh button', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $ingestion = Ingestion::factory()->running()->create();

    $page = visit(route('ingestions.show', $ingestion, false))->resize($width, $height);

    $page->assertNoSmoke()
        ->assertSee('Running')
        ->assertSee('Fetching reviews from Apple')
        ->assertDontSee('Refresh reviews');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "ingestion-running-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('picks up progress by polling', function () {
    $ingestion = Ingestion::factory()->running()->create();

    $page = visit(route('ingestions.show', $ingestion, false));
    $page->assertSee('Running');

    $ingestion->update(['status' => 'succeeded', 'reviews_new' => 42, 'finished_at' => now()]);

    $page->waitForText('Done')
        ->assertSee('42')
        ->assertSee('Refresh reviews');
});
