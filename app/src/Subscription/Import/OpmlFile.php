<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\Feed\FeedAddress;
use App\Feed\FeedTitle;

/**
 * The feeds of an OPML file that another reader exported. A feed is an outline with an address, and its folder is the
 * nearest outline around it. A feed listed twice, under any form of its address, is kept once: its first folder shows
 * it in the review, and it keeps all its folders for the categories.
 *
 * @see https://opml.org/spec2.opml
 */
final readonly class OpmlFile
{
    /**
     * @param list<OpmlFeed> $feeds   in the order of the file
     * @param int            $invalid the outlines whose address names no feed that RssBase follows
     */
    private function __construct(
        public array $feeds,
        public int $invalid,
    ) {}

    /**
     * @return ?self null when the content is no OPML document. A document type is refused too: the user sends the
     *               file, and a document type may declare entities that expand without end.
     */
    public static function read(string $content): ?self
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

        $body = null === $document->doctype ? self::bodyOf($document->documentElement) : null;

        return null === $body ? null : self::feedsOf($body);
    }

    private static function bodyOf(?\Dom\Element $root): ?\Dom\Element
    {
        if (null === $root || 'opml' !== $root->localName) {
            return null;
        }

        foreach ($root->children as $child) {
            if ('body' === $child->localName) {
                return $child;
            }
        }

        return null;
    }

    private static function feedsOf(\Dom\Element $body): self
    {
        $feeds = [];
        $invalid = 0;

        foreach ($body->getElementsByTagName('outline') as $outline) {
            $url = $outline->getAttribute('xmlUrl');
            if (null === $url) {
                continue;
            }

            $address = FeedAddress::tryFrom(trim($url));
            if (null === $address) {
                ++$invalid;

                continue;
            }

            $folder = self::folderOf($outline);
            $feeds[$address->recordKey()] = ($feeds[$address->recordKey()] ?? new OpmlFeed(
                $address,
                self::titleOf($outline),
                $folder,
            ))->in($folder);
        }

        return new self(array_values($feeds), $invalid);
    }

    private static function folderOf(\Dom\Element $outline): ?string
    {
        $parent = $outline->parentElement;

        return null !== $parent && 'outline' === $parent->localName ? self::titleOf($parent) : null;
    }

    private static function titleOf(\Dom\Element $outline): ?string
    {
        return FeedTitle::of($outline->getAttribute('title')) ?? FeedTitle::of($outline->getAttribute('text'));
    }
}
