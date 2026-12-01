<?php

use App\Enums\AiPurpose;
use App\Models\AiCall;

it('shows the usage totals without overflow', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];
    AiCall::forceCreate(aiCallRow('0.190000', AiPurpose::Answer));
    AiCall::forceCreate(aiCallRow('0.180000', AiPurpose::Themes, now()->subDay()));

    $page = visit(route('usage', absolute: false))->resize($width, $height);

    $page->assertNoSmoke()
        ->assertSee('AI usage')
        ->assertSee('$0.3700')
        ->assertSee('Scope checks');

    $page->assertVisible($viewport === 'mobile' ? '[data-testid="by-day-cards"]' : '[data-testid="by-day-table"]');

    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "usage-{$viewport}");
})->with(array_keys(VIEWPORTS));
