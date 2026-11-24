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
     * @return ?string an absolute http or https address, or null
     */
    public static function resolve(string $link, FeedAddress $document): ?string
    {
        $base = Url::parse($document->value);
        $url = null === $base ? null : Url::parse(trim($link), $base);

        if (null === $url || !\in_array($url->getScheme(), ['http', 'https'], strict: true)) {
            return null;
        }

        $address = $url->toAsciiString();

        return \strlen($address) <= self::MAX_LENGTH ? $address : null;
    }
}
