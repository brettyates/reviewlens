<?php

/*
 * The palette in resources/css/app.css (plan §2): text pairs must meet WCAG AA (4.5:1)
 * in light and dark.
 */

/**
 * The custom properties of the light `:root` block and of the dark `:root.dark` one
 * (the theme toggle and the pre-paint script set the class).
 *
 * @return array{light: array<string, string>, dark: array<string, string>}
 */
function paletteTokens(): array
{
    $css = (string) file_get_contents(resource_path('css/app.css'));

    $read = function (string $selector) use ($css): array {
        preg_match('/^'.preg_quote($selector, '/').'\s*\{(.*?)\}/ms', $css, $block);
        preg_match_all('/--([a-z0-9-]+):\s*([^;]+);/', $block[1] ?? '', $pairs, PREG_SET_ORDER);

        return collect($pairs)->mapWithKeys(fn (array $pair) => [$pair[1] => trim($pair[2])])->all();
    };

    $tokens = ['light' => $read(':root'), 'dark' => $read(':root.dark')];

    expect($tokens['light'])->toHaveKey('background')
        ->and($tokens['dark'])->toHaveKey('background');

    return $tokens;
}

function relativeLuminance(string $hex): float
{
    expect($hex)->toMatch('/^#[0-9a-f]{6}$/i');

    $channels = array_map(function (string $pair) {
        $c = hexdec($pair) / 255;

        return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }, str_split(substr($hex, 1), 2));

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function contrastRatio(string $a, string $b): float
{
    [$light, $dark] = [max(relativeLuminance($a), relativeLuminance($b)), min(relativeLuminance($a), relativeLuminance($b))];

    return ($light + 0.05) / ($dark + 0.05);
}

it('meets AA contrast for text pairs', function (string $mode, string $text, string $surface) {
    $tokens = paletteTokens()[$mode];

    expect(contrastRatio($tokens[$text], $tokens[$surface]))->toBeGreaterThanOrEqual(4.5);
})->with([
    ['light', 'foreground', 'background'],
    ['light', 'card-foreground', 'card'],
    ['light', 'primary-foreground', 'primary'],
    ['light', 'link', 'background'],
    ['light', 'link', 'card'],
    ['light', 'destructive', 'card'],
    ['dark', 'foreground', 'background'],
    ['dark', 'card-foreground', 'card'],
    ['dark', 'primary-foreground', 'primary'],
    ['dark', 'link', 'background'],
    ['dark', 'link', 'card'],
    ['dark', 'destructive', 'card'],
]);

it('uses the IndieBox accent for buttons, rings and charts', function () {
    foreach (paletteTokens() as $tokens) {
        expect($tokens['primary'])->toBe('#5e6ad2')
            ->and($tokens['ring'])->toBe('#5e6ad2')
            ->and($tokens['chart-1'])->toBe('#5e6ad2');
    }
});
