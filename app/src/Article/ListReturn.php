<?php

declare(strict_types=1);

namespace App\Article;

use Symfony\Component\Uid\Uuid;

/**
 * The list of articles that "Choose a feed" leads back to (ListPaths), with the article whose "Subscribe" led there:
 * after "Undo", the focus goes back to the button of its line.
 */
final readonly class ListReturn
{
    public function __construct(
        public string $path,
        public Uuid $article,
    ) {}
}
