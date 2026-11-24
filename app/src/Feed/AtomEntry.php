<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * An entry of an Atom 1.0 feed.
 *
 * @see https://www.rfc-editor.org/rfc/rfc4287#section-4.1.2
 */
final class AtomEntry
{
    public static function read(EntryNode $entry): ?FeedEntry
    {
        $id = $entry->text('atom:id');
        $url = $entry->link('(atom:link[not(@rel) or @rel="alternate"])[1]/@href');
        $titleElement = $entry->element('atom:title');
        $title = null === $titleElement ? null : FeedTitle::of(self::title($titleElement));
        $content = self::html($entry->element('atom:content[not(@src)]')) ?? self::html($entry->element(
            'atom:summary',
        ));
        $content = null === $content ? null : EntryNode::content($content);
        $date = $entry->text('atom:published');
        $identity = EntryNode::identity($id, $url, $title, $content);

        return (
            null === $identity
                ? null
                : new FeedEntry(
                    $identity,
                    $url,
                    $title,
                    EntryDate::read('' === $date ? $entry->text('atom:updated') : $date),
                    $entry->author(['atom:author/atom:name', '/atom:feed/atom:author/atom:name']),
                    $content,
                )
        );
    }

    /**
     * A title of type "html" holds markup, which a title shows as text.
     */
    private static function title(\Dom\Element $title): string
    {
        $text = $title->textContent ?? '';

        return 'html' === $title->getAttribute('type')
            ? html_entity_decode(strip_tags($text), \ENT_QUOTES | \ENT_HTML5)
            : $text;
    }

    /**
     * A text construct of Atom, as HTML.
     *
     * @see https://www.rfc-editor.org/rfc/rfc4287#section-3.1
     */
    private static function html(?\Dom\Element $text): ?string
    {
        if (null === $text) {
            return null;
        }

        $content = $text->textContent ?? '';

        return match (strtolower($text->getAttribute('type') ?? 'text')) {
            'html', 'text/html' => $content,
            // The markup is inside a div, which belongs to the construct and not to the content.
            'xhtml', 'application/xhtml+xml' => $text->firstElementChild?->innerHTML,
            'text', 'text/plain' => nl2br(htmlspecialchars($content, \ENT_QUOTES | \ENT_HTML5), use_xhtml: false),
            default => null,
        };
    }
}
