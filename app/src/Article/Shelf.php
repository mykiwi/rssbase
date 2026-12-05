<?php

declare(strict_types=1);

namespace App\Article;

/**
 * Where a reader keeps an article apart from its read state: "Favorites" keeps it until the reader removes it, "Read
 * later" until the reader removes it or checks it as read. Opening the article keeps it in both.
 */
enum Shelf: string
{
    case Favorites = 'favorites';
    case Later = 'later';
}
