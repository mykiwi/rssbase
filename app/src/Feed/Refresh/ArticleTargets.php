<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\ArticleBodies;
use App\Article\ArticleTarget;
use App\Entity\Feed;
use App\Repository\ArticleTargetRows;

/**
 * The catch-up of the targets of the articles of a feed (App\Article\ArticleTarget) that a reading finds behind the
 * version of the rule: the articles kept before the rule, or before a change of the rule or of the site of the feed.
 * A reading writes the targets of the articles that it finds new or changed; this computes them for all the articles
 * of the feed, from the contents of its file, once, after the reading, failed or not (ReadingResult::catchUp).
 */
final readonly class ArticleTargets
{
    /**
     * The articles written in one transaction.
     */
    private const int BATCH = 500;

    public function __construct(
        private ArticleTargetRows $rows,
        private ArticleBodies $bodies,
    ) {}

    public function catchUp(Feed $feed): void
    {
        $feedId = $feed->getId();
        if (null === $feedId || $feed->hasTargetsOf(ArticleTarget::VERSION)) {
            return;
        }

        $site = $feed->getSiteUrl() ?? $feed->getUrl();
        $urls = [];
        foreach ($this->rows->addressesOf($feedId) as [$id, $url]) {
            $urls[bin2hex($id)] = $url;
        }

        // An article without content has no row in the file, and no target: a reading writes no content for it.
        $targets = [];
        foreach ($this->bodies->contentsOf($feed->getRecordKey()) as $id => $content) {
            $key = bin2hex($id);
            if (!\array_key_exists($key, $urls)) {
                continue;
            }

            $targets[] = [$id, ArticleTarget::of($urls[$key], $content, $site)];
            if (self::BATCH === \count($targets)) {
                $this->rows->write($targets);
                $targets = [];
            }
        }

        $this->rows->write($targets);
        $feed->foundTargets(ArticleTarget::VERSION);
    }
}
