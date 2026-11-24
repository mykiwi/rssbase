<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * Reads the title, the site and the entries of an RSS 2.0 or Atom 1.0 feed. The document comes from any server: the
 * network is not reached while it is read, and its external entities are not loaded.
 *
 * @see https://www.rssboard.org/rss-specification
 * @see https://www.rfc-editor.org/rfc/rfc4287
 */
final class FeedDocument
{
    /**
     * The first entries of the document, which puts the most recent first: a feed that publishes its whole archive
     * would otherwise fill a reading with articles that no reader will scroll to.
     */
    public const int MAX_ENTRIES = 200;

    /**
     * Bytes of the content of an entry. A longer content is cut, and its markup is repaired when it is displayed.
     */
    public const int MAX_CONTENT_BYTES = 1_048_576;

    /**
     * The root of each format, its title, the link to its site and its entries. In Atom, the site is the first link
     * without a relation or with the relation "alternate".
     */
    private const array FORMATS = [
        ['/rss/channel', 'string(/rss/channel/title)', 'string(/rss/channel/link)', '/rss/channel/item'],
        [
            '/atom:feed',
            'string(/atom:feed/atom:title)',
            'string((/atom:feed/atom:link[not(@rel) or @rel="alternate"])[1]/@href)',
            '/atom:feed/atom:entry',
        ],
    ];

    private const array NAMESPACES = [
        'atom' => 'http://www.w3.org/2005/Atom',
        'content' => 'http://purl.org/rss/1.0/modules/content/',
        'dc' => 'http://purl.org/dc/elements/1.1/',
    ];

    /**
     * @param FeedAddress  $address  the address of the feed
     * @param ?FeedAddress $location the address the document came from, when a temporary redirection led there: its
     *                               links resolve against it
     *
     * @return ?Feed null when the document is not an RSS 2.0 or Atom 1.0 feed
     */
    public static function read(string $content, FeedAddress $address, ?FeedAddress $location = null): ?Feed
    {
        // The parser refuses an empty document.
        if ('' === $content) {
            return null;
        }

        try {
            $document = \Dom\XMLDocument::createFromString(
                $content,
                \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING,
            );
        } catch (\Exception) {
            return null;
        }

        $xpath = new \Dom\XPath($document);
        foreach (self::NAMESPACES as $prefix => $namespace) {
            $xpath->registerNamespace($prefix, $namespace);
        }
        $base = $location ?? $address;

        foreach (self::FORMATS as [$root, $title, $site, $entries]) {
            if ($xpath->query($root)->length > 0) {
                return new Feed(
                    $address,
                    FeedTitle::of(self::text($xpath, $title)),
                    WebAddress::resolve(self::text($xpath, $site), $base),
                    self::entries($xpath, $entries, $base),
                );
            }
        }

        return null;
    }

    /**
     * @return list<FeedEntry>
     */
    private static function entries(\Dom\XPath $xpath, string $expression, FeedAddress $base): array
    {
        $entries = [];
        foreach ($xpath->query($expression) as $node) {
            if (\count($entries) >= self::MAX_ENTRIES) {
                break;
            }

            $entry = new EntryNode($xpath, $node, $base);
            $entry =
                $node instanceof \Dom\Element && self::NAMESPACES['atom'] === $node->namespaceURI
                    ? AtomEntry::read($entry)
                    : RssItem::read($entry);
            if (null !== $entry) {
                $entries[$entry->identity] ??= $entry;
            }
        }

        return array_values($entries);
    }

    private static function text(\Dom\XPath $xpath, string $expression): string
    {
        $value = $xpath->evaluate($expression);

        return \is_string($value) ? $value : '';
    }
}
