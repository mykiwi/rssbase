<?php

declare(strict_types=1);

namespace App\AtProto\OAuth;

use App\AtProto\Identity\Did;

/**
 * The permissions a client requests, or the ones a provider granted: names separated by spaces.
 *
 * @see https://atproto.com/specs/permission
 */
final readonly class Scope implements \Stringable
{
    /**
     * Every grant includes it: it confirms the identity of the account.
     */
    private const string IDENTITY = 'atproto';

    /**
     * The access of an app password, which covers the records of every collection.
     *
     * @see https://atproto.com/specs/oauth#authorization-scopes
     */
    private const string GENERIC = 'transition:generic';

    public function __construct(
        public string $value,
    ) {}

    public function confirmsIdentity(): bool
    {
        return \in_array(self::IDENTITY, $this->permissions(), strict: true);
    }

    /**
     * Whether this grant allows every write the requested scope asks for. A provider may grant less than
     * requested: the identity alone when it does not know the permissions, or some collections only.
     */
    public function grantsWritesOf(self $requested): bool
    {
        $needed = $requested->repoPermissions();
        if ([] === $needed) {
            return false;
        }

        if (\in_array(self::GENERIC, $this->permissions(), strict: true)) {
            return true;
        }

        $granted = $this->repoPermissions();

        return array_all($needed, static fn(RepoPermission $permission): bool => $permission->isCoveredBy($granted));
    }

    /**
     * Whether this grant allows every access to spaces that the requested scope asks for.
     */
    public function grantsSpacesOf(self $requested, Did $account): bool
    {
        $needed = $requested->spacePermissions();
        $granted = $this->spacePermissions();

        return (
            [] !== $needed
            && array_all($needed, static fn(SpacePermission $permission): bool => $permission->isCoveredBy(
                $granted,
                $account,
            ))
        );
    }

    public function asksForSpaces(): bool
    {
        return [] !== $this->spacePermissions();
    }

    /**
     * The same scope without its permissions on spaces, for a provider that refuses them.
     */
    public function withoutSpaces(): self
    {
        return new self(implode(' ', array_filter(
            $this->permissions(),
            static fn(string $permission): bool => null === SpacePermission::tryFrom($permission),
        )));
    }

    /**
     * @return list<string>
     */
    private function permissions(): array
    {
        return explode(' ', $this->value);
    }

    /**
     * @return list<RepoPermission>
     */
    private function repoPermissions(): array
    {
        return array_values(array_filter(array_map(RepoPermission::tryFrom(...), $this->permissions())));
    }

    /**
     * @return list<SpacePermission>
     */
    private function spacePermissions(): array
    {
        return array_values(array_filter(array_map(SpacePermission::tryFrom(...), $this->permissions())));
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
