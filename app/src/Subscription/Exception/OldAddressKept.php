<?php

declare(strict_types=1);

namespace App\Subscription\Exception;

/**
 * The subscription moved to its new address, but the record of its old address could not be deleted: the account
 * follows both until it unsubscribes from the old one.
 */
final class OldAddressKept extends \RuntimeException {}
