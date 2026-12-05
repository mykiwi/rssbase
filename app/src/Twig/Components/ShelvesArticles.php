<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\Shelf;
use App\AtProto\Identity\Did;
use App\Repository\ShelvedArticleRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;

/**
 * The star and the clock of a line, which put its article in "Favorites" or "Read later", or take it out. The button
 * says which: a second click, or a click in another tab, does not undo the first.
 */
trait ShelvesArticles
{
    /**
     * @param string $id    the article, in RFC 4122 form
     * @param string $shelf the value of a Shelf
     */
    #[LiveAction]
    public function shelve(
        #[LiveArg]
        string $id,
        #[LiveArg]
        string $shelf,
        ShelvedArticleRepository $shelves,
        ClockInterface $clock,
    ): void {
        $did = $this->did();
        $place = Shelf::tryFrom($shelf);
        if (null !== $did && null !== $place && Uuid::isValid($id)) {
            $shelves->add($did, [Uuid::fromString($id)], $place, $clock->now());
        }
    }

    /**
     * @param string $id    the article, in RFC 4122 form
     * @param string $shelf the value of a Shelf
     */
    #[LiveAction]
    public function unshelve(#[LiveArg] string $id, #[LiveArg] string $shelf, ShelvedArticleRepository $shelves): void
    {
        $did = $this->did();
        $place = Shelf::tryFrom($shelf);
        if (null !== $did && null !== $place && Uuid::isValid($id)) {
            $shelves->remove($did, [Uuid::fromString($id)], $place);
        }
    }

    abstract private function did(): ?Did;
}
