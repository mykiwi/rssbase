<?php

declare(strict_types=1);

namespace App\Article\Analysis;

/**
 * A language model answered, but not in the form that RssBase asked for.
 */
final class InvalidAnswer extends \UnexpectedValueException {}
