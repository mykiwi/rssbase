<?php

declare(strict_types=1);

namespace App\Article;

/**
 * The text of a content, without its markup: what a reader reads of it.
 */
final class ArticleText
{
    /**
     * The words that a reader reads in a minute, as Miniflux counts them.
     */
    public const int WORDS_PER_MINUTE = 265;

    /**
     * Characters of the title of an article that its feed publishes without one, as microblogs do.
     */
    public const int TITLE_LENGTH = 80;

    /**
     * The first words of the text, cut between two words, for an article that has no title.
     *
     * @return ?string null when the content has no text
     */
    public static function titleOf(?string $html): ?string
    {
        $text = self::text($html);
        if ('' === $text) {
            return null;
        }

        if (mb_strlen($text) <= self::TITLE_LENGTH) {
            return $text;
        }

        $cut = mb_substr($text, start: 0, length: self::TITLE_LENGTH + 1);
        $space = mb_strrpos($cut, needle: ' ');
        $cut =
            false === $space || 0 === $space
                ? mb_substr($cut, start: 0, length: self::TITLE_LENGTH)
                : mb_substr($cut, start: 0, length: $space);

        return rtrim($cut, characters: " \u{A0},;:.-") . '…';
    }

    /**
     * @return ?int at least one minute, or null when the content has no text
     */
    public static function readingMinutes(?string $html): ?int
    {
        $words = self::words(self::text($html));

        return 0 === $words ? null : max(1, (int) ceil($words / self::WORDS_PER_MINUTE));
    }

    public static function words(string $text): int
    {
        $words = preg_match_all('/\S+/u', $text);

        return false === $words ? 0 : $words;
    }

    /**
     * The text on one line. Scripts and styles hold no text that a reader sees.
     */
    public static function text(?string $html): string
    {
        if (null === $html || '' === trim($html)) {
            return '';
        }

        $document = \Dom\HTMLDocument::createFromString("<!doctype html><body>{$html}", \LIBXML_NOERROR);
        foreach ($document->querySelectorAll('script, style, template') as $hidden) {
            if (!$hidden instanceof \Dom\Element) {
                continue;
            }

            $hidden->remove();
        }

        return trim(preg_replace('/\s+/u', replacement: ' ', subject: $document->body->textContent ?? '') ?? '');
    }
}
