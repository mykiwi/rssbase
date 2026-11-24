<?php

declare(strict_types=1);

namespace App\AtProto\Profile;

use App\AtProto\Cid;
use App\AtProto\JsonObject;

/**
 * What the public profile of an account shows of it. An account without a profile has neither name nor avatar.
 *
 * @see https://atproto.com/specs/xrpc
 */
final readonly class Profile
{
    /**
     * The label an account sets to stay hidden from visitors who are not signed in.
     */
    public const string HIDDEN_FROM_VISITORS = '!no-unauthenticated';

    /**
     * Graphemes: the limit of the lexicon, which a PDS does not have to enforce. The name stays in the session.
     *
     * @see https://github.com/bluesky-social/atproto/blob/main/lexicons/app/bsky/actor/profile.json
     */
    private const int MAX_DISPLAY_NAME = 64;

    public function __construct(
        public ?string $displayName = null,
        public ?Cid $avatar = null,
        public bool $hiddenFromVisitors = false,
    ) {}

    public static function fromRecord(JsonObject $value): self
    {
        $displayName = (string) grapheme_substr(
            trim($value->string('displayName') ?? ''),
            offset: 0,
            length: self::MAX_DISPLAY_NAME,
        );
        $avatar = $value->object('avatar')?->object('ref')?->string('$link');

        return new self(
            '' === $displayName ? null : $displayName,
            Cid::tryFrom($avatar ?? ''),
            self::isHidden($value->object('labels') ?? new JsonObject([])),
        );
    }

    /**
     * @see https://atproto.com/specs/label#self-labels-in-records
     */
    private static function isHidden(JsonObject $selfLabels): bool
    {
        foreach ($selfLabels->objects('values') as $label) {
            if (Profile::HIDDEN_FROM_VISITORS === $label->string('val')) {
                return true;
            }
        }

        return false;
    }
}
