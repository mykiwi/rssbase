<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * The feeds that an HTML page announces in its head, by a link of relation "alternate" to an RSS or Atom document.
 *
 * @see https://www.rssboard.org/rss-autodiscovery
 */
final class FeedPage
{
    private const array FEED_TYPES = ['application/rss+xml', 'application/atom+xml'];

    /**
     * @return list<FeedCandidate> the announced feeds, each once, in the order of the page
     */
    public static function candidates(string $html, FeedAddress $page): array
    {
        // The parser refuses an empty document.
        if ('' === $html) {
            return [];
        }

        $document = \Dom\HTMLDocument::createFromString($html, \LIBXML_NOERROR);
        $base = $document->querySelector('base[href]')?->getAttribute('href');
        $base = null === $base ? $page : FeedAddress::tryFrom(WebAddress::resolve($base, $page) ?? '') ?? $page;

        $candidates = [];
        foreach ($document->querySelectorAll('link[rel][href][type]') as $link) {
            $candidate = $link instanceof \Dom\Element ? self::candidate($link, $base) : null;
            if (null !== $candidate) {
                $candidates[$candidate->address->recordKey()] ??= $candidate;
            }
        }

        return array_values($candidates);
    }

    private static function candidate(\Dom\Element $link, FeedAddress $base): ?FeedCandidate
    {
        $relations = explode(' ', strtolower(FeedTitle::of($link->getAttribute('rel')) ?? ''));
        $type = strtolower(trim($link->getAttribute('type') ?? ''));
        $address = FeedAddress::tryFrom(WebAddress::resolve($link->getAttribute('href') ?? '', $base) ?? '');

        if (
            null === $address
            || !\in_array('alternate', $relations, strict: true)
            || !\in_array($type, self::FEED_TYPES, strict: true)
        ) {
            return null;
        }

        return new FeedCandidate($address, FeedTitle::of($link->getAttribute('title')) ?? $address->value);
    }
}
