<?php

declare(strict_types=1);

namespace App\AtProto\Space;

/**
 * Whether the PDS of an account serves spaces.
 */
enum SpaceSupport: string
{
    case Present = 'present';
    case Absent = 'absent';

    /**
     * The PDS did not answer in a way that tells.
     */
    case Unknown = 'unknown';
}
