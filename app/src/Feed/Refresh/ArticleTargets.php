<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\ArticleAddress;
use App\Article\ArticleBodies;
use App\Article\ArticleTarget;
use App\Article\LinkedSite;
use App\Entity\Feed;
use App\Repository\ArticleTargetRows;
use Symfony\Component\Uid\Uuid;

/**
 * The catch-up of the targets of the articles of a feed (App\Article\ArticleTarget) that a reading finds behind the
 * version of the rule: the articles kept before the rule, or before a change of the rule or of the site of the feed.
 * A reading writes the targets of the articles that it finds new or changed; this computes them for all the articles
 * of the feed, from the contents of its file, once, after the reading, failed or not (ReadingResult::catchUp). With
 * the target go its key and whether the address of the entry leaves the site of the feed, which depend on that site,
 * and the copies of the articles whose key or site changed (App\Repository\ArticleCopies::rekeyEntries()).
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
        $articles = [];
        foreach ($this->rows->articlesOf($feedId) as $article) {
            $articles[bin2hex($article['id'])] = $article;
        }

        // An article without content has no row in the file, and no target: a reading writes no content for it.
        $targets = [];
        foreach ($this->bodies->contentsOf($feed->getRecordKey()) as $id => $content) {
            $key = bin2hex($id);
            if (\array_key_exists($key, $articles)) {
                $targets[$key] = ArticleTarget::of($articles[$key]['url'], $content, $site);
            }
        }

        $rows = [];
        $copies = [];
        foreach ($articles as $key => $article) {
            $target = $targets[$key] ?? null;
            $row = [
                ...$article,
                'target' => $target,
                'targetKey' => ArticleAddress::keyOf($target),
                'leavesSite' => null !== LinkedSite::of($article['url'], $site),
            ];
            if ($row === $article) {
                continue;
            }

            $rows[] = $row;
            if (
                null !== $article['addressKey']
                && ($row['targetKey'] !== $article['targetKey'] || $row['leavesSite'] !== $article['leavesSite'])
            ) {
                $copies[] = [Uuid::fromBinary($article['id']), $article['addressKey'], $article['targetKey']];
            }

            if (self::BATCH === \count($rows)) {
                $this->rows->write($rows, $copies);
                [$rows, $copies] = [[], []];
            }
        }

        $this->rows->write($rows, $copies);
        $feed->foundTargets(ArticleTarget::VERSION);
    }
}
