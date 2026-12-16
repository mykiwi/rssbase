<?php

declare(strict_types=1);

namespace App\Subscription;

use App\Article\ArticleLine;
use App\AtProto\Identity\Did;
use App\Feed\Announced\AnnouncedFeeds;
use App\Feed\FeedCandidate;
use App\Repository\ArticleRepository;
use App\Repository\FollowedFeedSites;
use App\Security\AtProtoUser;
use Symfony\Component\Uid\Uuid;

/**
 * Which lines of a page propose "Subscribe" to the site that they name, for a session that may write subscriptions:
 * the lines of a feed in the category "aggregator" that name another site than the one of their feed, whose pages
 * announce feeds, of a site that the account does not follow (FollowedSites). The feeds of the account are read only for a page with such a
 * line.
 */
final readonly class SiteProposals
{
    public function __construct(
        private FollowedFeedSites $feeds,
        private ArticleRepository $articles,
    ) {}

    /**
     * @param list<ArticleLine> $lines
     *
     * @return list<ArticleLine>
     */
    public function of(AtProtoUser $user, array $lines): array
    {
        if (!$user->canWrite || !array_any($lines, self::offersFeeds(...))) {
            return $lines;
        }

        return $this->among($user->did, $lines);
    }

    /**
     * The proposal of the line of an article, read again for the account: a click names the article, never the feeds.
     *
     * @return ?array{site: string, feeds: non-empty-list<FeedCandidate>} the site that the line names and the feeds
     *                                                                    that it proposes, or null when it proposes no
     *                                                                    subscription
     */
    public function ofArticle(AtProtoUser $user, Uuid $article): ?array
    {
        $line = $this->articles->findReadable($user->did, $article)?->line;
        $proposed = null === $line ? null : array_first($this->of($user, [$line]));
        $site = $proposed?->linkedSite()?->name;
        $feeds = true === $proposed?->proposesSubscription
            ? AnnouncedFeeds::candidates($proposed->announcedFeeds ?? [])
            : [];

        return null === $site || [] === $feeds ? null : ['site' => $site, 'feeds' => $feeds];
    }

    /**
     * @param list<ArticleLine> $lines
     *
     * @return list<ArticleLine>
     */
    private function among(Did $did, array $lines): array
    {
        $followed = FollowedSites::of($this->feeds->of($did));

        return array_map(static fn(ArticleLine $line): ArticleLine => self::offersFeeds($line)
            && !$followed->cover($line)
                ? $line->proposingSubscription()
                : $line, $lines);
    }

    private static function offersFeeds(ArticleLine $line): bool
    {
        return [] !== ($line->announcedFeeds ?? []) && null !== $line->linkedSite();
    }
}
