<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

use App\Article\LinkedSite;

/**
 * The site and the sections of the address of an article: the beginnings of its path, "/sport/" then
 * "/sport/tennis-de-table/", that other articles of its feed may share. The last segment is the article itself. A
 * section stops at the first segment made of digits, alone or with dashes, dots or underscores: a year, a date or an
 * id, which group no articles by subject. A change of these rules counts the new articles only: a migration that calls
 * StatisticsRebuild::run counts the kept ones again.
 */
final readonly class ArticleSections
{
    /**
     * @param string       $site  the host as a reader reads it, without "www.", or '' for an article without a web
     *                            address
     * @param list<string> $paths from the widest, each with its decoded characters: "/sport/", "/sport/été/"
     */
    private function __construct(
        public string $site,
        public array $paths,
    ) {}

    public static function of(?string $address): self
    {
        $url = null === $address ? null : LinkedSite::web($address);
        $host = $url?->getUnicodeHost();
        if (null === $url || null === $host) {
            return new self('', []);
        }

        $segments = explode('/', trim($url->getPath(), characters: '/'));
        array_pop($segments);

        $paths = [];
        $path = '/';
        foreach ($segments as $segment) {
            $segment = self::decoded($segment);
            if ('' === $segment || 1 === preg_match('/^[\d._-]*\d[\d._-]*$/', $segment)) {
                break;
            }

            $path .= "{$segment}/";
            $paths[] = $path;
        }

        return new self(LinkedSite::siteName($host), $paths);
    }

    /**
     * A segment stays encoded when its decoded form is no valid UTF-8, or holds a slash or a control character, which
     * would read as another path.
     */
    private static function decoded(string $segment): string
    {
        // The parser of the address encodes the characters that are not ASCII, the control characters and the spaces.
        if (!str_contains($segment, '%')) {
            return $segment;
        }

        $decoded = rawurldecode($segment);

        return 1 === preg_match('~^[^/\p{Cc}]*$~u', $decoded) ? $decoded : $segment;
    }
}
