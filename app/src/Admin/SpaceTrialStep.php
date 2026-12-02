<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * A step of the trial of the space, in the order it runs.
 */
enum SpaceTrialStep: string
{
    case List = 'list';
    case Write = 'write';
    case Read = 'read';
    case Delete = 'delete';
    case Gone = 'gone';
}
