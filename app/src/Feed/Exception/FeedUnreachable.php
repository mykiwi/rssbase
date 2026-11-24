<?php

declare(strict_types=1);

namespace App\Feed\Exception;

/**
 * The address does not answer: no server, an error, too many redirections, an address of a private network, or no
 * address at all.
 */
final class FeedUnreachable extends \RuntimeException {}
