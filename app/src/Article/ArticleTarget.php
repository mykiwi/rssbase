<?php

declare(strict_types=1);

namespace App\Article;

use App\Article\Content\ContentDom;
use App\Feed\FeedAddress;
use App\Feed\WebAddress;

/**
 * The article that an entry of an aggregator relays: the first link of its content, in the order of the text, that
 * leads to another site than the one of its feed. A reader who puts the feed in the category "aggregator" sees it
 * instead of the address of the entry. Only an entry that stays on the site of its feed, or has no address, looks for
 * one: an entry that already leads elsewhere keeps its address. The same for every reader of the feed, kept in
 * article.target_url at each reading.
 */
final class ArticleTarget
{
    /**
     * The version of this rule: the feeds whose targets an older version computed compute them again at their next
     * reading (App\Feed\Refresh\ArticleTargets).
     */
    public const int VERSION = 1;

    /**
     * The name of the category, folded (App\Subscription\CategoryName::fold()): "Aggregator" is the same category,
     * "aggregators" is not.
     */
    public const string CATEGORY = 'aggregator';

    /**
     * @param ?string $url      the address of the entry
     * @param ?string $content  the content of the entry, as the feed gives it
     * @param string  $feedSite the site of the feed, else the address of the feed
     *
     * @return ?string an absolute http or https address
     */
    public static function of(?string $url, ?string $content, string $feedSite): ?string
    {
        if (null !== $url && null !== LinkedSite::of($url, $feedSite)) {
            return null;
        }

        $dom = null === $content || '' === trim($content) ? null : ContentDom::parse($content);
        if (null === $dom) {
            return null;
        }

        // The relative links resolve as on the page of the entry, so a link to the site of the feed stays on it.
        $base = FeedAddress::tryFrom($url ?? $feedSite);
        foreach ($dom->elements('a[href]') as $link) {
            $href = $link->getAttribute('href') ?? '';
            $address = null === $base
                ? LinkedSite::web(trim($href))?->toAsciiString()
                : WebAddress::resolve($href, $base);
            if (null !== $address && null !== LinkedSite::of($address, $feedSite)) {
                return $address;
            }
        }

        return null;
    }
}
