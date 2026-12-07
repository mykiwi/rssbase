<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * The name of a category as the lexicon keeps it: on one line, without the spaces around it, 64 graphemes and 640
 * bytes at most.
 */
final class CategoryName
{
    public const int MAX_GRAPHEMES = 64;
    private const int MAX_BYTES = 640;

    /**
     * @return ?string null when nothing is left of the typed text
     */
    public static function of(string $typed): ?string
    {
        $name = trim(preg_replace('/\s+/u', replacement: ' ', subject: $typed) ?? '');

        return '' === $name ? null : $name;
    }

    public static function isTooLong(string $name): bool
    {
        $graphemes = grapheme_strlen($name);

        return !\is_int($graphemes) || $graphemes > self::MAX_GRAPHEMES || \strlen($name) > self::MAX_BYTES;
    }

    /**
     * The form that makes two names one category: "Sport" and "sport", "École" and "école" in any normalization.
     */
    public static function fold(string $name): string
    {
        $composed = \Normalizer::normalize($name, \Normalizer::FORM_C);

        return mb_convert_case(false === $composed ? $name : $composed, \MB_CASE_FOLD, encoding: 'UTF-8');
    }
}
