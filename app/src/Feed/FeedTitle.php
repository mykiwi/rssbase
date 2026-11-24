<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * The title of a feed as the lexicon keeps it: on one line, without the spaces around it, 512 graphemes at most.
 */
final class FeedTitle
{
    private const int MAX_GRAPHEMES = 512;

    public static function of(?string $text): ?string
    {
        $title = trim(preg_replace('/\s+/u', replacement: ' ', subject: $text ?? '') ?? '');
        $cut = '' === $title ? false : grapheme_substr($title, offset: 0, length: self::MAX_GRAPHEMES);

        return false === $cut ? null : $cut;
    }
}
