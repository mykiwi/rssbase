<?php

declare(strict_types=1);

namespace App\Feed\Exception;

/**
 * The address answers, with a document larger than the reader reads.
 */
final class FeedTooLarge extends \RuntimeException {}
