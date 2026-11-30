<?php

it('renders the welcome page without errors or horizontal overflow', function (string $viewport) {
    [$width, $height] = VIEWPORTS[$viewport];

    $page = visit('/')->resize($width, $height);

    $page->assertNoSmoke();
    assertNoHorizontalOverflow($page);
    $page->screenshot(filename: "welcome-{$viewport}");
})->with(array_keys(VIEWPORTS));
