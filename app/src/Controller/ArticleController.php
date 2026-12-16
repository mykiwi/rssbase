<?php

declare(strict_types=1);

namespace App\Controller;

use App\Article\ArticleLists;
use App\Article\ListPaths;
use App\Article\ReadState;
use App\Article\Shelf;
use App\Repository\AccountFeedCategoryRepository;
use App\Repository\ArticleRepository;
use App\Repository\ArticleSources;
use App\Security\AtProtoUser;
use App\Subscription\SiteProposals;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * The page of an article, which marks it as read. "Previous" and "Next" follow the list that the reader comes from:
 * the unread articles, the feed, the category or the shelf that "from" names, or the history. An article of a feed that the account
 * does not follow, or no longer, is not found.
 */
final class ArticleController extends AbstractController
{
    private const string ID = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}';

    public function __construct(
        private readonly AccountFeedCategoryRepository $categories,
        private readonly ArticleSources $sources,
    ) {}

    #[Route('/articles/{id}', name: 'article_show', requirements: ['id' => self::ID], methods: ['GET'])]
    public function show(
        Uuid $id,
        ArticleRepository $articles,
        ArticleLists $lists,
        ReadState $readState,
        #[MapQueryParameter]
        ?string $from = null,
    ): Response {
        $did = $this->user()->did;
        $article = $articles->findReadable($did, $id) ?? throw $this->createNotFoundException(
            'No such article to read.',
        );
        $readState->open($did, $id);
        $category = str_starts_with((string) $from, ArticleLists::CATEGORY)
            ? $this->categories->nameOf($did, substr((string) $from, \strlen(ArticleLists::CATEGORY)))
            : null;
        $from =
            \in_array($from, [$article->line->feed->key, ArticleLists::HISTORY], strict: true)
            || null !== Shelf::tryFrom((string) $from)
            || null !== $category
                ? $from
                : null;
        [$previous, $next] = $lists->neighbors($did, $article->line, $from);

        return $this->render('article/show.html.twig', [
            'article' => $article,
            'from' => $from,
            'category' => $category,
            'previous' => $previous,
            'next' => $next,
            'sources' => $this->sources->of($did, $id),
        ]);
    }

    /**
     * The original of the article, on its site, which marks it as read: the article that it relays, for an account
     * that puts its feed in the category "aggregator" (App\Article\ArticleTarget). The address comes from the article,
     * never from the request.
     */
    #[Route('/articles/{id}/original', name: 'article_original', requirements: ['id' => self::ID], methods: ['GET'])]
    public function original(Uuid $id, ArticleRepository $articles, ReadState $readState): RedirectResponse
    {
        $did = $this->user()->did;
        $url = $articles->findReadable($did, $id)?->line->address() ?? throw $this->createNotFoundException(
            'No such article to read on its site.',
        );
        $readState->open($did, $id);

        return $this->redirect($url);
    }

    /**
     * "Choose a feed" for the line of an article whose page announces several feeds (App\Subscription\SiteProposals),
     * in private. The feeds come from the article, and the form leads back to the list that "from" names.
     */
    #[Route('/articles/{id}/subscribe', name: 'article_subscribe', requirements: ['id' => self::ID], methods: ['GET'])]
    public function subscribe(
        Uuid $id,
        SiteProposals $proposals,
        ListPaths $paths,
        #[MapQueryParameter]
        ?string $from = null,
    ): Response {
        $proposal = $proposals->ofArticle($this->user(), $id) ?? throw $this->createNotFoundException(
            'No feed of its site to follow.',
        );
        $back = null === $from ? null : $paths->of($from);

        return $this->render('subscriptions/choose.html.twig', [
            'typed' => $proposal['site'],
            'candidates' => $proposal['feeds'],
            'private' => true,
            'back' => null === $back ? null : $from,
            'back_path' => $back,
            'article' => $id->toRfc4122(),
        ]);
    }

    private function user(): AtProtoUser
    {
        $user = $this->getUser();

        return $user instanceof AtProtoUser ? $user : throw $this->createAccessDeniedException();
    }
}
