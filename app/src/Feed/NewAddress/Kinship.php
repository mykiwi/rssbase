<?php

declare(strict_types=1);

namespace App\Feed\NewAddress;

use App\Article\ArticleAddress;
use App\Entity\Feed;
use App\Feed\Feed as ReadFeed;
use App\Feed\FeedAddress;
use App\Feed\FeedEntry;
use App\Repository\SharedArticles;
use App\Subscription\CategoryName;
use Uri\WhatWg\Url;

/**
 * Chooses the feed that replaces a failing one among the candidates found on its site (Candidates). A candidate is
 * proposed only when it shares the address of an article with the failing feed, or has its title. The one that shares
 * the most articles wins, then the one with the same title, then the first candidate.
 */
final readonly class Kinship
{
    public function __construct(
        private SharedArticles $shared,
    ) {}

    /**
     * @param list<ReadFeed> $candidates in the order in which they win a tie (Candidates)
     */
    public function closest(Feed $feed, array $candidates): ?FeedAddress
    {
        $feedId = $feed->getId() ?? throw new \LogicException('The feed is not stored.');
        $title = self::folded($feed->getTitle());
        $ranked = [];
        foreach ($candidates as $position => $found) {
            $shared = $this->shared->count($feedId, self::addressKeys($found));
            $sameTitle = null !== $title && $title === self::folded($found->title);
            if ($shared > 0 || $sameTitle) {
                $ranked[] = [[-$shared, $sameTitle ? 0 : 1, $position], $found->address];
            }
        }

        usort($ranked, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        return $ranked[0][1] ?? null;
    }

    /**
     * The address of an entry with a fragment points into a page, as the entries of a feed of comments do
     * ("/post/#comment-12"): it names no article of its own, though its key is the one of the article.
     *
     * @return list<string> the keys of the addresses of the entries (App\Article\ArticleAddress), each once
     */
    private static function addressKeys(ReadFeed $feed): array
    {
        $keys = array_map(static fn(FeedEntry $entry): ?string => self::articleKey($entry->url), $feed->entries);

        return array_values(array_unique(array_filter($keys, static fn(?string $key): bool => null !== $key)));
    }

    private static function articleKey(?string $address): ?string
    {
        $url = Url::parse($address ?? '');

        return null === $url || null !== $url->getFragment() ? null : ArticleAddress::keyOf($address);
    }

    /**
     * The title without its case and its spaces: "My Blog" and "myblog" are one title.
     */
    private static function folded(?string $title): ?string
    {
        return null === $title
            ? null
            : CategoryName::fold(preg_replace('/\s+/u', replacement: '', subject: $title) ?? $title);
    }
}
