<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Pds;
use App\AtProto\OAuth\TokenSet;

/**
 * The import of the subscriptions of Skyreader of an account, which the worker of Messenger runs after a login. It
 * holds the tokens of the session, to write in the repository of the account: config/packages/messenger.yaml keeps
 * no message after its attempt.
 */
final readonly class ImportFromSkyreader
{
    public function __construct(
        public Pds $pds,
        #[\SensitiveParameter]
        public TokenSet $tokens,
    ) {}
}
