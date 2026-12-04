<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Did;

/**
 * Open a feed of an import. The message names the line, never its address: the address of a private feed may hold a
 * secret, and the queue keeps its messages in a database.
 */
final readonly class OpenImportLine
{
    public function __construct(
        public int $line,
        public Did $account,
    ) {}
}
