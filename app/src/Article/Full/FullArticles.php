<?php

declare(strict_types=1);

namespace App\Article\Full;

use App\AtProto\Identity\Did;
use App\Mercure\AccountListener;
use App\Mercure\Listening;
use App\Repository\ArticleRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The full articles that the readers ask for: the worker fetches them from their sites, and the page of the reader who
 * asked listens for the end. The fetching never happens in the request of the page: a site may take 15 seconds.
 */
final readonly class FullArticles
{
    public function __construct(
        private ArticleRepository $articles,
        private MessageBusInterface $bus,
        private AccountListener $listener,
        #[Target('full_articles')]
        private RateLimiterFactoryInterface $limiter,
        private ClockInterface $clock,
    ) {}

    /**
     * @return bool false when the account asked for too many full articles in the last minute: it waits
     */
    public function request(Did $did, Uuid $article): bool
    {
        if (!$this->limiter->create($did->value)->consume()->isAccepted()) {
            return false;
        }

        $this->listener->open();
        if ($this->articles->requestFullText($article, $this->clock->now())) {
            $this->bus->dispatch(new FetchFullArticle($article->toRfc4122(), $did));
        }

        return true;
    }

    public function isUnderWay(FullArticle $full): bool
    {
        return $full->isUnderWay($this->clock->now());
    }

    public function hasFailed(FullArticle $full): bool
    {
        return $full->hasFailed($this->clock->now());
    }

    public function listening(FullArticle $full): ?Listening
    {
        return $this->isUnderWay($full) ? $this->listener->current() : null;
    }
}
