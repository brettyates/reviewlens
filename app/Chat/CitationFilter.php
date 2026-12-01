<?php

namespace App\Chat;

/**
 * Keeps only citations of reviews the model was given (all of one subject): the
 * cited_review_ids list and the inline [R123] markers. Invalid markers are removed from the
 * text, and an answer left with no valid citation gets a note.
 */
final class CitationFilter
{
    public const NO_CITATIONS_NOTE = 'No supporting reviews were cited.';

    /**
     * @param  list<int>  $cited
     * @param  list<int>  $validIds
     * @return array{text: string, ids: list<int>}
     */
    public static function apply(string $text, array $cited, array $validIds, bool $requireCitation = true): array
    {
        $valid = array_flip($validIds);

        // "[R1, R2]" and "[R1,R2]" become "[R1] [R2]", so each marker is checked on its own.
        $text = (string) preg_replace_callback(
            '/\[(R\d+(?:\s*,\s*R\d+)+)\]/',
            fn (array $match) => implode(' ', array_map(fn (string $id) => '['.trim($id).']', explode(',', $match[1]))),
            $text,
        );

        $kept = [];
        $removed = false;

        $text = (string) preg_replace_callback('/\s?\[R(\d+)\]/', function (array $match) use ($valid, &$kept, &$removed): string {
            $id = (int) $match[1];

            if (! isset($valid[$id])) {
                $removed = true;

                return '';
            }

            $kept[$id] = $id;

            return $match[0];
        }, $text);

        foreach ($cited as $id) {
            if (isset($valid[$id])) {
                $kept[$id] = $id;
            }
        }

        // Tidy the gaps a removed marker leaves before punctuation.
        $text = trim($removed ? (string) preg_replace('/[ \t]+([.,;:!?])/', '$1', $text) : $text);

        if ($requireCitation && $kept === []) {
            $text = $text === '' ? self::NO_CITATIONS_NOTE : $text."\n\n".self::NO_CITATIONS_NOTE;
        }

        return ['text' => $text, 'ids' => array_values($kept)];
    }
}
