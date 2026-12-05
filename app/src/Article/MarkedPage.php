<?php

declare(strict_types=1);

namespace App\Article;

use Symfony\Component\Uid\Uuid;

/**
 * A page of articles just marked as read, or the article of a check, which "Undo" makes unread again and shows again.
 * Plain strings, as a prop of a live component: Live rebuilds it from the browser, and signs it so that the browser
 * cannot change it.
 */
final class MarkedPage
{
    /** @var list<string> the articles that became read, in RFC 4122 form */
    public array $articles = [];

    /** @var list<string> the articles that a check took out of "Read later", in RFC 4122 form */
    public array $later = [];

    /** The cursors of the page (App\Article\ListCursor), which "Undo" shows again. */
    public ?string $before = null;
    public ?string $after = null;

    /**
     * @param list<Uuid> $articles
     * @param list<Uuid> $later
     */
    public static function of(array $articles, ?string $before = null, ?string $after = null, array $later = []): self
    {
        $marked = new self();
        $marked->articles = self::strings($articles);
        $marked->later = self::strings($later);
        $marked->before = $before;
        $marked->after = $after;

        return $marked;
    }

    public function at(?string $before, ?string $after): self
    {
        $marked = clone $this;
        $marked->before = $before;
        $marked->after = $after;

        return $marked;
    }

    /**
     * @return list<string> the articles that the message counts, in RFC 4122 form
     */
    public function shown(): array
    {
        return array_values(array_unique([...$this->articles, ...$this->later]));
    }

    /**
     * @return list<Uuid>
     */
    public function ids(): array
    {
        return self::uuids($this->articles);
    }

    /**
     * @return list<Uuid>
     */
    public function laterIds(): array
    {
        return self::uuids($this->later);
    }

    /**
     * @param list<Uuid> $ids
     *
     * @return list<string>
     */
    private static function strings(array $ids): array
    {
        return array_map(static fn(Uuid $id): string => $id->toRfc4122(), $ids);
    }

    /**
     * @param list<string> $ids
     *
     * @return list<Uuid>
     */
    private static function uuids(array $ids): array
    {
        return array_values(array_map(Uuid::fromString(...), array_filter($ids, Uuid::isValid(...))));
    }
}
