<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ArticleBodies;
use App\Article\ArticleContent;
use App\Article\Full\FullArticles;
use App\Article\ReadableArticle;
use App\Repository\ArticleRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The content of an article, cleaned for the page: the full article once fetched, else the content of its feed. "Get
 * the full article" asks the worker for it; the page listens until it comes, and every reader of the feed sees it
 * then.
 */
#[AsLiveComponent]
final class ArticleReader
{
    use DefaultActionTrait;

    /** The id of the article, in RFC 4122 form. */
    #[LiveProp]
    public string $article = '';

    /** The account asked for too many full articles in the last minute. */
    #[LiveProp]
    public bool $tooManyRequests = false;

    private ?ReadableArticle $readable = null;

    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly ArticleBodies $bodies,
        private readonly ArticleContent $content,
        private readonly FullArticles $fullArticles,
        private readonly Security $security,
    ) {}

    public function getReadable(): ?ReadableArticle
    {
        $user = $this->security->getUser();

        return $this->readable ??= $user instanceof AtProtoUser && Uuid::isValid($this->article)
            ? $this->articles->findReadable($user->did, Uuid::fromString($this->article))
            : null;
    }

    /**
     * @return string HTML that ArticleContent cleaned, empty when there is no content
     */
    public function getHtml(): string
    {
        $readable = $this->getReadable();
        if (null === $readable) {
            return '';
        }

        $body = $this->bodies->read($readable->line->feed->key, $readable->line->place->id);

        return $this->content->html($body->fullContent ?? $body->content, $readable->base());
    }

    public function getFullArticles(): FullArticles
    {
        return $this->fullArticles;
    }

    #[LiveAction]
    public function fetchFull(): void
    {
        $user = $this->security->getUser();
        $readable = $this->getReadable();

        if ($user instanceof AtProtoUser && null !== $readable && !$readable->full->isFetched()) {
            $this->tooManyRequests = !$this->fullArticles->request($user->did, $readable->line->place->id);
            $this->readable = null;
        }
    }
}
