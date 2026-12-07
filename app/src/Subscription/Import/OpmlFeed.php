<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\Feed\FeedAddress;

/**
 * A feed that an OPML file lists, with the title and the folder that the other reader gave it. A feed listed in
 * several folders shows in the first one in the review, and keeps all of them for the categories.
 */
final readonly class OpmlFeed
{
    /**
     * @param list<string> $folders every folder that lists the feed, in the order of the file
     */
    public function __construct(
        public FeedAddress $address,
        public ?string $title,
        public ?string $folder,
        public array $folders = [],
    ) {}

    /**
     * The same feed, listed in one more folder.
     */
    public function in(?string $folder): self
    {
        return (
            null === $folder || \in_array($folder, $this->folders, strict: true)
                ? $this
                : new self($this->address, $this->title, $this->folder, [...$this->folders, $folder])
        );
    }
}
