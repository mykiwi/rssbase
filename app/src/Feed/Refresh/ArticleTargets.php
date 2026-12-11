<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\ArticleAddress;
use App\Article\ArticleBodies;
use App\Article\ArticleTarget;
use App\Article\LinkedSite;
use App\Entity\Feed;
use App\Repository\ArticleTargetRows;

/**
 * The catch-up of the targets of the articles of a feed (App\Article\ArticleTarget) that a reading finds behind the
 * version of the rule: the articles kept before the rule, or before a change of the rule or of the site of the feed.
 * A reading writes the targets of the articles that it finds new or changed; this computes them for all the articles
 * of the feed, from the contents of its file, once, after the reading, failed or not (ReadingResult::catchUp). With
 * the target go its key and whether the address of the entry leaves the site of the feed, which depend on that site.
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
        $addresses = [];
        foreach ($this->rows->addressesOf($feedId) as [$id, $url]) {
            $addresses[bin2hex($id)] = [$id, $url];
        }

        // An article without content has no row in the file, and no target: a reading writes no content for it.
        $targets = [];
        foreach ($this->bodies->contentsOf($feed->getRecordKey()) as $id => $content) {
            $key = bin2hex($id);
            if (\array_key_exists($key, $addresses)) {
                $targets[$key] = ArticleTarget::of($addresses[$key][1], $content, $site);
            }
        }

        $rows = [];
        foreach ($addresses as $key => [$id, $url]) {
            $target = $targets[$key] ?? null;
            $rows[] = [$id, $target, ArticleAddress::keyOf($target), null !== LinkedSite::of($url, $site)];
            if (self::BATCH === \count($rows)) {
                $this->rows->write($rows);
                $rows = [];
            }
        }

        $this->rows->write($rows);
        $feed->foundTargets(ArticleTarget::VERSION);
    }
}
