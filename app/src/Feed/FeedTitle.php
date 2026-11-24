<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * The title of a feed as the lexicon keeps it: on one line, without the spaces around it, 512 graphemes and 5120
 * bytes at most, cut between two graphemes.
 */
final class FeedTitle
{
    private const int MAX_GRAPHEMES = 512;
    private const int MAX_BYTES = 5120;

    public static function of(?string $text): ?string
    {
        $title = trim(preg_replace('/\s+/u', replacement: ' ', subject: $text ?? '') ?? '');
        $cut = '' === $title ? false : grapheme_substr($title, offset: 0, length: self::MAX_GRAPHEMES);
        $cut = false === $cut ? false : grapheme_extract($cut, self::MAX_BYTES, \GRAPHEME_EXTR_MAXBYTES);

        return false === $cut || '' === $cut ? null : $cut;
    }
}
