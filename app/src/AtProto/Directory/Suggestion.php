<?php

declare(strict_types=1);

namespace App\AtProto\Directory;

use App\AtProto\Cid;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\AtProto\JsonObject;

/**
 * An account that the directory offers for what a visitor typed. Its handle is the one the directory
 * knows: the login resolves it again before anything trusts it.
 */
final readonly class Suggestion
{
    /**
     * The label an account sets to stay hidden from visitors who are not signed in.
     */
    private const string HIDDEN_FROM_VISITORS = '!no-unauthenticated';

    public function __construct(
        public Did $did,
        public Handle $handle,
        public ?string $displayName,
        public ?Cid $avatar,
    ) {}

    /**
     * @return ?self null for an account that cannot or must not be suggested
     *
     * @see https://docs.bsky.app/docs/api/app-bsky-actor-search-actors-typeahead
     */
    public static function fromActor(JsonObject $actor): ?self
    {
        $did = Did::tryFrom($actor->string('did') ?? '');
        $handle = Handle::tryFrom($actor->string('handle') ?? '');

        if (null === $did || null === $handle || $handle->equals(Handle::invalid()) || self::isHidden($actor)) {
            return null;
        }

        $displayName = trim($actor->string('displayName') ?? '');

        return new self($did, $handle, '' === $displayName ? null : $displayName, self::avatarOf($actor, $did));
    }

    private static function isHidden(JsonObject $actor): bool
    {
        foreach ($actor->objects('labels') as $label) {
            if (self::HIDDEN_FROM_VISITORS === $label->string('val')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The directory gives the address of the image on its CDN: only its CID is kept, as RssBase builds the
     * address of the thumbnail itself.
     */
    private static function avatarOf(JsonObject $actor, Did $did): ?Cid
    {
        $path = (string) parse_url($actor->string('avatar') ?? '', \PHP_URL_PATH);
        $prefix = "/img/avatar/plain/{$did->value}/";

        if (!str_starts_with($path, $prefix)) {
            return null;
        }

        return Cid::tryFrom(explode('@', substr($path, \strlen($prefix)))[0]);
    }
}
