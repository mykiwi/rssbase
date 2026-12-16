<?php

declare(strict_types=1);

namespace App\Article;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The address of a list of articles from its name among ArticleLists, which "Choose a feed" leads back to: a page of
 * RssBase only, never an address that the request gives.
 */
final readonly class ListPaths
{
    /**
     * The name of "Articles", the unread articles of the account, whose name among ArticleLists is null.
     */
    public const string ARTICLES = 'articles';

    public function __construct(
        private UrlGeneratorInterface $urls,
    ) {}

    /**
     * @param string $list ARTICLES, or a name of ArticleLists::lines()
     *
     * @return ?string null for a name of no list
     */
    public function of(string $list): ?string
    {
        $shelf = Shelf::tryFrom($list);
        $category = str_starts_with($list, ArticleLists::CATEGORY)
            ? substr($list, \strlen(ArticleLists::CATEGORY))
            : '';

        return match (true) {
            self::ARTICLES === $list => $this->urls->generate('feeds'),
            ArticleLists::HISTORY === $list => $this->urls->generate('history'),
            null !== $shelf => $this->urls->generate($shelf->value),
            '' !== $category => $this->urls->generate('categories_show', ['name' => $category]),
            1 === preg_match('/^[a-z2-7]{52}$/D', $list) => $this->urls->generate('feeds_show', ['key' => $list]),
            default => null,
        };
    }
}
