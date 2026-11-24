<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * What an address answered, at the end of its redirections.
 */
final readonly class FetchedDocument
{
    /**
     * @param FeedAddress $kept     the address to read next time: the one at the end of the permanent redirections,
     *                              or the one before the first temporary redirection
     * @param FeedAddress $location the address that answered, which the links of the document resolve against
     * @param bool        $modified false when the server answered 304: the document did not change, and the answer
     *                              has no content
     */
    public function __construct(
        public FeedAddress $kept,
        public FeedAddress $location,
        public string $content,
        public Validators $validators = new Validators(),
        public bool $modified = true,
    ) {}
}
