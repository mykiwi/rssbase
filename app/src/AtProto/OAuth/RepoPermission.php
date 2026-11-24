<?php

declare(strict_types=1);

namespace App\AtProto\OAuth;

/**
 * A permission of a scope on the records of a repository: "repo:<collection>", or "repo?collection=<a>&collection=<b>"
 * for several collections, with "action" parameters that limit what it allows. Without them, it allows every action.
 *
 * @see https://atproto.com/specs/permission#repo
 */
final readonly class RepoPermission
{
    private const string RESOURCE = 'repo';
    private const string EVERY_COLLECTION = '*';
    private const array EVERY_ACTION = ['create', 'update', 'delete'];

    /**
     * @param non-empty-list<string> $collections
     * @param non-empty-list<string> $actions
     */
    private function __construct(
        private array $collections,
        private array $actions,
    ) {}

    public static function tryFrom(string $permission): ?self
    {
        [$resource, $query] = array_pad(explode('?', $permission, limit: 2), length: 2, value: '');
        [$name, $positional] = array_pad(explode(':', $resource, limit: 2), length: 2, value: null);
        $parameters = self::parameters($query);
        $named = $parameters['collection'] ?? [];

        // The specification forbids naming a collection both ways.
        if (self::RESOURCE !== $name || null !== $positional && [] !== $named) {
            return null;
        }

        $collections = null === $positional ? $named : [rawurldecode($positional)];

        return [] === $collections ? null : new self($collections, $parameters['action'] ?? self::EVERY_ACTION);
    }

    /**
     * A provider may grant what was requested in several permissions: one per collection, or one per action.
     *
     * @param list<self> $granted
     */
    public function isCoveredBy(array $granted): bool
    {
        foreach ($this->collections as $collection) {
            foreach ($this->actions as $action) {
                if (!array_any($granted, static fn(self $permission): bool => $permission->allows(
                    $collection,
                    $action,
                ))) {
                    return false;
                }
            }
        }

        return true;
    }

    private function allows(string $collection, string $action): bool
    {
        return (
            \in_array($action, $this->actions, strict: true)
            && array_any(
                $this->collections,
                static fn(string $allowed): bool => self::EVERY_COLLECTION === $allowed || $collection === $allowed,
            )
        );
    }

    /**
     * Not parse_str(): it keeps only the last value of a parameter repeated without "[]".
     *
     * @return array<string, non-empty-list<string>>
     */
    private static function parameters(string $query): array
    {
        $parameters = [];
        foreach (explode('&', $query) as $pair) {
            if ('' === $pair) {
                continue;
            }

            [$name, $value] = array_pad(explode('=', $pair, limit: 2), length: 2, value: '');
            $parameters[rawurldecode($name)][] = rawurldecode($value);
        }

        return $parameters;
    }
}
