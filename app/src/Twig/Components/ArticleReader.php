<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ArticleBodies;
use App\Article\ArticleContent;
use App\Repository\ArticleRepository;
use App\Security\AtProtoUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The content of an article, as its feed publishes it, cleaned for the page.
 */
#[AsLiveComponent]
final class ArticleReader
{
    use DefaultActionTrait;

    /** The id of the article, in RFC 4122 form. */
    #[LiveProp]
    public string $article = '';

    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly ArticleBodies $bodies,
        private readonly ArticleContent $content,
        private readonly Security $security,
    ) {}

    /**
     * @return string HTML that ArticleContent cleaned, empty when the feed publishes no content
     */
    public function getHtml(): string
    {
        $user = $this->security->getUser();
        $readable = $user instanceof AtProtoUser && Uuid::isValid($this->article)
            ? $this->articles->findReadable($user->did, Uuid::fromString($this->article))
            : null;

        if (null === $readable) {
            return '';
        }

        $body = $this->bodies->read($readable->line->feed->key, $readable->line->place->id);

        return $this->content->html($body->fullContent ?? $body->content, $readable->base());
    }
}
