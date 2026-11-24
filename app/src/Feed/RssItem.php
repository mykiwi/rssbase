<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * An item of an RSS 2.0 feed, with the extensions that feeds use for its content and its date.
 *
 * @see https://www.rssboard.org/rss-specification#hrelementsOfLtitemgt
 * @see https://web.resource.org/rss/1.0/modules/content/
 */
final class RssItem
{
    public static function read(EntryNode $item): ?FeedEntry
    {
        $guid = $item->text('guid');
        $isPermaLink = 'false' !== strtolower($item->text('guid/@isPermaLink'));
        $url = $item->link('link') ?? ($isPermaLink ? WebAddress::resolve($guid, $item->base) : null);
        // Feeds escape the markup of a title, which RSS defines as plain text.
        $title = FeedTitle::of(html_entity_decode($item->text('title'), \ENT_QUOTES | \ENT_HTML5));
        $encoded = $item->text('content:encoded');
        $content = EntryNode::content('' === $encoded ? $item->text('description') : $encoded);
        $date = $item->text('pubDate');
        $identity = EntryNode::identity($guid, $url, $title, $content);

        return (
            null === $identity
                ? null
                : new FeedEntry(
                    $identity,
                    $url,
                    $title,
                    EntryDate::read('' === $date ? $item->text('dc:date') : $date),
                    $item->author(['dc:creator', 'author']),
                    $content,
                )
        );
    }
}
