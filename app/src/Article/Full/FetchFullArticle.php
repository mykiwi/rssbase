<?php

declare(strict_types=1);

namespace App\Article\Full;

use App\AtProto\Identity\Did;

/**
 * Fetch the full article from its site, for a reader who waits on its page.
 */
final readonly class FetchFullArticle
{
    /**
     * @param string $article the id of the article, in RFC 4122 form
     */
    public function __construct(
        public string $article,
        public Did $announceTo,
    ) {}
}
