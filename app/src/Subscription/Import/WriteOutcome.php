<?php

declare(strict_types=1);

namespace App\Subscription\Import;

enum WriteOutcome
{
    /** The lines that were ready are in the account, or none was. */
    case Written;

    /** The last lines are in the account: this writing ended the import. */
    case Finished;

    /** Few lines are ready while the worker opens others: they wait for more, as each writing reads the account. */
    case Waiting;

    /** The account or its provider did not answer: the lines wait for the next writing. */
    case Unreachable;

    /** The provider no longer lets RssBase write the subscriptions, or the library: an approval is needed. */
    case Refused;
}
