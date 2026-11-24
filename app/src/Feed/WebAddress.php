<?php

declare(strict_types=1);

namespace App\Feed;

use Uri\WhatWg\Url;

/**
 * The links that feeds and pages hold, resolved against the address of the document, as a browser does.
 */
final class WebAddress
{
    private const int MAX_LENGTH = 2048;

    /**
     * An empty link names no address: resolved, it would name the document itself.
     *
     * @return ?string an absolute http or https address, or null
     */
    public static function resolve(string $link, FeedAddress $document): ?string
    {
        $link = trim($link);
        $base = '' === $link ? null : Url::parse($document->value);
        $url = null === $base ? null : Url::parse($link, $base);

        if (null === $url || !\in_array($url->getScheme(), ['http', 'https'], strict: true)) {
            return null;
        }

        $address = $url->toAsciiString();

        return \strlen($address) <= self::MAX_LENGTH ? $address : null;
    }
}
