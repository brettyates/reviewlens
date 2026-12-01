<?php

/*
 * The app icon set (plan §4). Public files are served by the web server, not Laravel,
 * so this checks the files; tests/Browser/ShellTest.php checks the browser loads them.
 */

it('ships the favicon set and the footer icon in light and dark', function (string $path, ?int $width) {
    $file = public_path($path);

    expect(is_file($file))->toBeTrue("Missing public/{$path}");

    if ($width !== null) {
        expect(getimagesize($file)[0] ?? null)->toBe($width);
    }
})->with([
    'favicon.ico' => ['favicon.ico', null],
    'favicon.svg' => ['favicon.svg', null],
    'dark favicon' => ['favicon-dark.png', 32],
    'apple touch icon' => ['apple-touch-icon.png', 180],
    'footer icon, light' => ['brand/icon-light@2x.png', null],
    'footer icon, dark' => ['brand/icon-dark@2x.png', null],
]);

it('makes the SVG favicon follow the colour scheme', function () {
    expect((string) file_get_contents(public_path('favicon.svg')))->toContain('prefers-color-scheme: dark');
});

it('links every favicon from the app shell', function () {
    $html = $this->withHeader('User-Agent', CHROME_UA)->get(route('home'))->assertOk()->getContent();

    expect($html)->toContain('<link rel="icon" href="/favicon.ico" sizes="any">')
        ->toContain('<link rel="icon" href="/favicon.svg" type="image/svg+xml">')
        ->toContain('<link rel="icon" href="/favicon-dark.png" type="image/png" media="(prefers-color-scheme: dark)">')
        ->toContain('<link rel="apple-touch-icon" href="/apple-touch-icon.png">');
});
