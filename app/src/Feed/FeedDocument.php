<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * Reads the title and the site of an RSS 2.0 or Atom 1.0 feed. The document comes from any server: the network is
 * not reached while it is read, and its external entities are not loaded.
 *
 * @see https://www.rssboard.org/rss-specification
 * @see https://www.rfc-editor.org/rfc/rfc4287
 */
final class FeedDocument
{
    /**
     * The root of each format, its title and the link to its site. In Atom, the site is the first link without a
     * relation or with the relation "alternate".
     */
    private const array FORMATS = [
        ['/rss/channel', 'string(/rss/channel/title)', 'string(/rss/channel/link)'],
        [
            '/atom:feed',
            'string(/atom:feed/atom:title)',
            'string((/atom:feed/atom:link[not(@rel) or @rel="alternate"])[1]/@href)',
        ],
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
        $xpath->registerNamespace('atom', namespace: 'http://www.w3.org/2005/Atom');

        foreach (self::FORMATS as [$root, $title, $site]) {
            if ($xpath->query($root)->length > 0) {
                return new Feed(
                    $address,
                    FeedTitle::of(self::text($xpath, $title)),
                    WebAddress::resolve(self::text($xpath, $site), $location ?? $address),
                );
            }
        }

        return null;
    }

    private static function text(\Dom\XPath $xpath, string $expression): string
    {
        $value = $xpath->evaluate($expression);

        return \is_string($value) ? $value : '';
    }
}
