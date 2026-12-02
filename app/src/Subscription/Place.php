<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * Where a subscription lives: in the repository of the account, public; in its library, a personal space; or in
 * RssBase, for an account whose provider does not serve spaces yet.
 */
enum Place: string
{
    case Repository = 'repository';
    case Space = 'space';
    case Local = 'local';

    public function isPrivate(): bool
    {
        return self::Repository !== $this;
    }
}
