<?php

use App\Models\Ingestion;
use App\Models\Review;
use App\Models\Subject;

it('shows the ingest form and saved apps without overflowing', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $long = Subject::factory()->create([
        'name' => 'An Extraordinarily Long App Name That Keeps Going '.str_repeat('Unbreakable', 8).' And Going',
        'locale' => 'gb',
        'last_ingested_at' => now(),
    ]);
    Review::factory()->count(3)->for($long)->create();
    Ingestion::factory()->for($long)->succeeded(3)->create();
    Subject::factory()->create(['name' => 'Short']);

    $page = visit('/')->resize($width, $height);

    $page->assertNoSmoke()
        ->assertSee('App Store link')
        ->assertVisible('#url')
        ->assertVisible('#country')
        ->assertVisible('button[type="submit"]')
        ->assertSee('Saved apps')
        ->assertSee('Short');

    if ($viewport === 'mobile') {
        $page->assertVisible('[data-testid="saved-cards"]')->assertMissing('[data-testid="saved-table"]');
    } else {
        $page->assertVisible('[data-testid="saved-table"]')->assertMissing('[data-testid="saved-cards"]');
    }

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "home-{$viewport}");
})->with(array_keys(VIEWPORTS));

it('shows an empty state with no saved apps', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $page = visit('/')->resize($width, $height);

    $page->assertNoSmoke()
        ->assertSee('No saved apps yet')
        ->assertVisible('button[type="submit"]');

    assertNoHorizontalOverflow($page);
})->with(array_keys(VIEWPORTS));
