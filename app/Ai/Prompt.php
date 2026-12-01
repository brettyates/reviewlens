<?php

namespace App\Ai;

use App\Models\Subject;
use RuntimeException;

/**
 * Prompt files in resources/prompts. A prompt's version is its file name plus the first 12
 * hex of its sha256, so each ai_calls row says exactly which text was sent.
 */
final class Prompt
{
    /**
     * @return array{0: string, 1: string} the template and its version
     */
    public static function load(string $file): array
    {
        $contents = @file_get_contents(resource_path('prompts/'.$file));

        if ($contents === false) {
            throw new RuntimeException("Missing prompt {$file}");
        }

        return [$contents, $file.'@'.substr(hash('sha256', $contents), 0, 12)];
    }

    /**
     * The template with the subject's placeholders filled in. Nothing per-conversation goes
     * in, so the rendered prompt (and the cache prefix) is stable per subject.
     *
     * @return array{0: string, 1: string} the rendered prompt and its version
     */
    public static function render(string $file, Subject $subject): array
    {
        [$template, $version] = self::load($file);

        return [strtr($template, self::placeholders($subject)), $version];
    }

    /**
     * @return array<string, string>
     */
    public static function placeholders(Subject $subject): array
    {
        return [
            '{kind}' => $subject->kind->value,
            '{subject_name}' => $subject->name,
            '{provider_name}' => self::providerName($subject),
            '{locale_name}' => self::localeName($subject),
        ];
    }

    public static function providerName(Subject $subject): string
    {
        return $subject->provider === 'app_store' ? 'Apple App Store' : $subject->provider;
    }

    public static function localeName(Subject $subject): string
    {
        /** @var array<string, string> $storefronts */
        $storefronts = config('reviews.app_store.storefronts');

        return $storefronts[$subject->locale] ?? strtoupper($subject->locale);
    }
}
