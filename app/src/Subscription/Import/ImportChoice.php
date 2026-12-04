<?php

declare(strict_types=1);

namespace App\Subscription\Import;

enum ImportChoice: string
{
    case Public = 'public';
    case Private = 'private';
    case Ignore = 'ignore';
}
