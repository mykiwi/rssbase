<?php

declare(strict_types=1);

namespace App\Feed\Icon;

use App\Feed\FeedAddress;
use App\Feed\WebAddress;

/**
 * The icon that the page of a site announces in its head, else the one that browsers ask for at the root of the
 * site.
 *
 * @see https://html.spec.whatwg.org/multipage/links.html#rel-icon
 */
final class SiteIcon
{
    public static function of(string $html, FeedAddress $page): ?string
    {
        $document = '' === $html ? null : \Dom\HTMLDocument::createFromString($html, \LIBXML_NOERROR);

        foreach ($document?->querySelectorAll('link[rel][href]') ?? [] as $link) {
            $relations = $link instanceof \Dom\Element
                ? explode(' ', strtolower($link->getAttribute('rel') ?? ''))
                : [];
            if ($link instanceof \Dom\Element && \in_array('icon', $relations, strict: true)) {
                $icon = WebAddress::resolve($link->getAttribute('href') ?? '', $page);
                if (null !== $icon) {
                    return $icon;
                }
            }
        }

        return WebAddress::resolve('/favicon.ico', $page);
    }
}
