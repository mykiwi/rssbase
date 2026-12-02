<?php

declare(strict_types=1);

namespace App\AtProto\Space;

use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\JsonObject;
use App\AtProto\Space\Exception\SpaceRefused;
use App\AtProto\Xrpc\PdsAccess;
use App\AtProto\Xrpc\PdsAnswer;

/**
 * What an answer of the PDS about a space means: a body, a refusal of the access, or a PDS in trouble.
 */
final class SpaceAnswer
{
    /**
     * @throws SpaceRefused
     * @throws ProviderUnreachable
     */
    public static function bodyOf(PdsAnswer $answer, PdsAccess $access): JsonObject
    {
        if ($answer->succeeded()) {
            return $answer->body;
        }

        if ($answer->refusesAccess()) {
            throw new SpaceRefused(\sprintf(
                '"%s" refused the space: %s.',
                $access->pds,
                $answer->error() ?? $answer->status,
            ));
        }

        throw new ProviderUnreachable(\sprintf('"%s" answered %d about a space.', $access->pds, $answer->status));
    }
}
