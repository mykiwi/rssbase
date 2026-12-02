<?php

declare(strict_types=1);

namespace App\AtProto\OAuth;

use App\AtProto\Identity\Did;

/**
 * A permission of a scope on spaces: "space:<type>", with the parameters that select the spaces ("authority", "skey")
 * and those that say what it allows in them ("collection", "action", "manage").
 *
 * A provider that does not know the permission drops it, and "transition:generic" never covers a space.
 *
 * @see https://github.com/bluesky-social/proposals/tree/main/0016-permissioned-data#oauth-scopes
 */
final readonly class SpacePermission
{
    private const string RESOURCE = 'space';
    private const string READ = 'read';
    private const string READ_SELF = 'read_self';
    private const array DEFAULT_ACTIONS = ['read', 'create', 'update', 'delete'];

    /**
     * @param list<string>           $collections none for the collections that the declaration of the type lists, which
     *                                            the provider writes out when it grants the permission
     * @param non-empty-list<string> $actions
     * @param list<string>           $manage
     */
    private function __construct(
        private SpaceSelection $spaces,
        private array $collections,
        private array $actions,
        private array $manage,
    ) {}

    public static function tryFrom(string $permission): ?self
    {
        [$resource, $query] = array_pad(explode('?', $permission, limit: 2), length: 2, value: '');
        [$name, $spaceType] = array_pad(explode(':', $resource, limit: 2), length: 2, value: '');

        if (self::RESOURCE !== $name || '' === $spaceType) {
            return null;
        }

        $parameters = ScopeParameters::of($query);
        $spaces = new SpaceSelection(
            rawurldecode($spaceType),
            ...array_map(static fn(array $values): string => $values[0], array_intersect_key($parameters, [
                'authority' => true,
                'skey' => true,
            ])),
        );

        return new self(
            $spaces,
            $parameters['collection'] ?? [],
            $parameters['action'] ?? self::DEFAULT_ACTIONS,
            $parameters['manage'] ?? [],
        );
    }

    /**
     * A provider may grant what was requested in several permissions, and write "self" as the DID of the account.
     *
     * @param list<self> $granted
     */
    public function isCoveredBy(array $granted, Did $account): bool
    {
        $covering = array_values(array_filter($granted, fn(self $permission): bool => $permission->spaces->covers(
            $this->spaces,
            $account,
        )));

        // A request without collections asks for those of the declaration, which only "*" is known to cover.
        $collections = [] === $this->collections ? [SpaceSelection::ANY] : $this->collections;

        foreach ($this->actions as $action) {
            foreach ($collections as $collection) {
                if (!array_any($covering, static fn(self $permission): bool => $permission->allows(
                    $action,
                    $collection,
                ))) {
                    return false;
                }
            }
        }

        return array_all(
            $this->manage,
            static fn(string $operation): bool => array_any($covering, static fn(self $permission): bool => \in_array(
                $operation,
                $permission->manage,
                strict: true,
            )),
        );
    }

    private function allows(string $action, string $collection): bool
    {
        $granted =
            \in_array($action, $this->actions, strict: true)
            || self::READ_SELF === $action && \in_array(self::READ, $this->actions, strict: true);

        // Reading a space is all or nothing: it does not depend on the collection.
        if (\in_array($action, [self::READ, self::READ_SELF], strict: true)) {
            return $granted;
        }

        return $granted
        && array_any(
            $this->collections,
            static fn(string $allowed): bool => SpaceSelection::ANY === $allowed || $collection === $allowed,
        );
    }
}
