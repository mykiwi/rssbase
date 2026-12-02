<?php

declare(strict_types=1);

namespace App\AtProto\Space;

use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\JsonObject;
use App\AtProto\Repo\PdsAnswer;
use App\AtProto\Space\Exception\SpaceRefused;

/**
 * What an answer of the PDS about a space means: a body, a refusal of the access, or a PDS in trouble.
 */
final class SpaceAnswer
{
    private const array REFUSALS = [401, 403];

    /**
     * @throws SpaceRefused
     * @throws ProviderUnreachable
     */
    public static function bodyOf(PdsAnswer $answer, PdsAccess $access): JsonObject
    {
        if ($answer->status >= 200 && $answer->status < 300) {
            return $answer->body;
        }

        if (!$answer->asksForNonce() && \in_array($answer->status, self::REFUSALS, strict: true)) {
            throw new SpaceRefused(\sprintf(
                '"%s" refused the space: %s.',
                $access->pds,
                $answer->error() ?? $answer->status,
            ));
        }

        throw new ProviderUnreachable(\sprintf('"%s" answered %d about a space.', $access->pds, $answer->status));
    }
}
