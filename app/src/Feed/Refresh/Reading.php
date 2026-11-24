<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Feed\Feed;
use App\Feed\FetchedDocument;

/**
 * A reading of a feed that the site answered.
 */
final readonly class Reading
{
    /**
     * @param ?Feed $feed null when the document did not change since the previous reading
     */
    public function __construct(
        public FetchedDocument $document,
        public ?Feed $feed,
    ) {}
}
