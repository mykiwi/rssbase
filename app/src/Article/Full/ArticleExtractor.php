<?php

declare(strict_types=1);

namespace App\Article\Full;

use fivefilters\Readability\ParseException;
use fivefilters\Readability\Readability;

/**
 * The text of an article in the page of its site, without the navigation, the comments and the other parts of the
 * page, as the reader view of Firefox finds it. The result is raw: ArticleContent cleans it for display.
 */
final class ArticleExtractor
{
    /**
     * Characters of text below which the page holds no article: Readability then gives its best attempt, such as the
     * menu of the page.
     */
    private const int MIN_LENGTH = 200;

    /**
     * @return ?string HTML, or null when the page holds no text that reads as an article
     */
    public static function extract(string $page, string $url): ?string
    {
        try {
            $article = new Readability(fixRelativeURLs: true, originalURL: $url)->parse($page);
        } catch (ParseException) {
            return null;
        }

        return $article->hasContent() && ($article->length ?? 0) >= self::MIN_LENGTH ? $article->content : null;
    }
}
