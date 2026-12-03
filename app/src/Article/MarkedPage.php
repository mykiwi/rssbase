<?php

declare(strict_types=1);

namespace App\Article;

use Symfony\Component\Uid\Uuid;

/**
 * A page of articles just marked as read, which "Undo" makes unread again and shows again. Plain strings, as a prop of
 * a live component: Live rebuilds it from the browser, and signs it so that the browser cannot change it.
 */
final class MarkedPage
{
    /** @var list<string> the articles that became read, in RFC 4122 form */
    public array $articles = [];

    /** The cursors of the page (App\Article\ListCursor), which "Undo" shows again. */
    public ?string $before = null;
    public ?string $after = null;

    /**
     * @param list<Uuid> $articles
     */
    public static function of(array $articles, ?string $before, ?string $after): self
    {
        $marked = new self();
        $marked->articles = array_map(static fn(Uuid $id): string => $id->toRfc4122(), $articles);
        $marked->before = $before;
        $marked->after = $after;

        return $marked;
    }

    /**
     * @return list<Uuid>
     */
    public function ids(): array
    {
        return array_values(array_map(Uuid::fromString(...), array_filter($this->articles, Uuid::isValid(...))));
    }
}
