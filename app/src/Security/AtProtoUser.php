<?php

declare(strict_types=1);

namespace App\Security;

use App\AtProto\Cid;
use App\AtProto\HttpsUrl;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The account signed in on this browser, as its provider confirmed it at login. It lives in the session
 * and is never loaded again: the account trace in the database is not a source of authentication.
 */
final readonly class AtProtoUser implements UserInterface
{
    /**
     * @param ?Cid $avatar the avatar of the profile, which /avatars relays as the login suggestions do
     * @param bool $canWrite whether the provider granted every write that RssBase requested, or less
     * @param ?string $displayName the name of the profile, read at login like the avatar
     */
    public function __construct(
        public Did $did,
        public Handle $handle,
        public ?Cid $avatar = null,
        public bool $canWrite = false,
        public ?string $displayName = null,
    ) {}

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    /**
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        return $this->did->value;
    }

    /**
     * A session lasts up to 90 days without a visit. Those opened before 2026-11-24 hold "avatarUrl", the address
     * of the avatar on the PDS, which a readonly class cannot take as a property: without this method, they would
     * fail on every request. The CID comes from that address. They hold no display name either: the header shows the
     * handle alone until the next login.
     *
     * @param array<array-key, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        $this->__construct(
            self::required($data['did'] ?? null, Did::class),
            self::required($data['handle'] ?? null, Handle::class),
            self::avatarOf($data['avatar'] ?? null, $data['avatarUrl'] ?? null),
            true === ($data['canWrite'] ?? false),
            \is_string($data['displayName'] ?? null) ? $data['displayName'] : null,
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function required(mixed $value, string $class): object
    {
        return $value instanceof $class ? $value : throw new \UnexpectedValueException('The session holds no account.');
    }

    private static function avatarOf(mixed $avatar, mixed $avatarUrl): ?Cid
    {
        return $avatar instanceof Cid ? $avatar : self::cidOf($avatarUrl);
    }

    private static function cidOf(mixed $avatarUrl): ?Cid
    {
        if (!$avatarUrl instanceof HttpsUrl) {
            return null;
        }

        $query = [];
        parse_str((string) parse_url($avatarUrl->value, \PHP_URL_QUERY), $query);

        return \is_string($query['cid'] ?? null) ? Cid::tryFrom($query['cid']) : null;
    }
}
