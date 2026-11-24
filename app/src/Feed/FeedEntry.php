<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * An entry of a feed, as the document gives it. The identity stays the same when the site publishes the entry again
 * or modifies it: the guid of RSS or the id of Atom, else the link, else the title and the content.
 */
final readonly class FeedEntry
{
    /**
     * @param string              $identity    a SHA-256 digest, 32 bytes
     * @param ?string             $title       on one line, as a feed title
     * @param ?\DateTimeImmutable $publishedAt in UTC, null when the document gives no date it can read
     * @param ?string             $content     HTML, as the site publishes it
     */
    // The fields of an entry, which no smaller group would name better.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public string $identity,
        public ?string $url,
        public ?string $title,
        public ?\DateTimeImmutable $publishedAt,
        public ?string $author,
        public ?string $content,
    ) {}
}
