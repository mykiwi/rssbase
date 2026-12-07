<?php

declare(strict_types=1);

namespace App\Feed\Statistics;

/**
 * A line of the tree of the sections of a feed: a site, a section, or the articles without a section.
 */
final readonly class Section
{
    /**
     * @param ?string       $name     the site, "lemonde.fr", or the section, "/sport/tennis-de-table/", null for the
     *                                articles without a section
     * @param float         $share    of all the articles of the feed, from 0 to 1
     * @param ?float        $perDay   since the first article of the line, null for the articles without a section
     * @param list<Section> $children the most furnished first
     */
    public function __construct(
        public ?string $name,
        public int $count,
        public float $share,
        public ?float $perDay,
        public array $children = [],
    ) {}

    public function isSite(): bool
    {
        return null !== $this->name && !str_starts_with($this->name, '/');
    }
}
