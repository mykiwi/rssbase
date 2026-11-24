<?php

declare(strict_types=1);

namespace App\Feed\Exception;

/**
 * The address answers, but with a page that announces no feed, or with a feed that cannot be read.
 */
final class NoFeedFound extends \RuntimeException {}
