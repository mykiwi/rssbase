<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ListPaths;
use App\Security\AtProtoUser;
use App\Subscription\FollowedFromChoice;
use App\Subscription\SiteProposals;
use App\Subscription\SiteSubscriber;
use App\Subscription\SiteSubscription;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\TwigComponent\Attribute\PostMount;

/**
 * "Subscribe" of a line, which follows in private the feed that the page of its article announces, with "Undo" for
 * 8 seconds, without leaving the list. A page that announces several feeds leads to "Choose a feed", which leads back
 * to the list.
 */
trait SubscribesToSites
{
    use ComponentToolsTrait;

    /** The feed just followed, which "Undo" leaves: Live signs the props it does not write. */
    #[LiveProp]
    public ?SiteSubscription $subscribed = null;

    /** The translation key of why the last "Subscribe", or its "Undo", changed nothing. */
    #[LiveProp]
    public ?string $subscriptionError = null;

    /**
     * @param string $id the article of the line, in RFC 4122 form
     */
    /**
     * The feed that "Choose a feed" followed, when it leads back to this list: the same message, with "Undo".
     */
    #[PostMount]
    public function showTheFeedFollowedFromChoice(): void
    {
        $this->subscribed ??= $this->followedFromChoice()->take();
    }

    #[LiveAction]
    public function subscribeToSite(
        #[LiveArg]
        string $id,
        SiteProposals $proposals,
        SiteSubscriber $subscriber,
        UrlGeneratorInterface $urls,
    ): ?RedirectResponse {
        [$this->subscribed, $this->subscriptionError] = [null, null];
        $user = $this->user();
        $article = Uuid::isValid($id) ? Uuid::fromString($id) : null;
        $proposal = null === $user || null === $article ? null : $proposals->ofArticle($user, $article);
        if (null === $user || null === $article || null === $proposal) {
            return null;
        }

        [$feed, $other] = [$proposal['feeds'][0], $proposal['feeds'][1] ?? null];
        if (null !== $other) {
            return new RedirectResponse($urls->generate('article_subscribe', [
                'id' => $article->toRfc4122(),
                'from' => $this->getList() ?? ListPaths::ARTICLES,
            ]));
        }

        $subscribed = $subscriber->subscribe($user, $feed->address, $article);
        if ($subscribed instanceof TranslatableMessage) {
            $this->subscriptionError = $subscribed->getMessage();

            return null;
        }

        $this->subscribed = $subscribed;
        $this->emit(UnreadCount::CHANGED);

        return null;
    }

    /**
     * "Undo": the account leaves the feed just followed, and the button comes back on the lines of its site. A failure
     * keeps the message, to try again.
     */
    #[LiveAction]
    public function undoSubscription(SiteSubscriber $subscriber): void
    {
        $user = $this->user();
        $subscribed = $this->subscribed;
        if (null === $user || null === $subscribed) {
            return;
        }

        $this->subscriptionError = $subscriber->undo($user->did, $subscribed)?->getMessage();
        if (null === $this->subscriptionError) {
            $this->subscribed = null;
            $this->emit(UnreadCount::CHANGED);
        }
    }

    /**
     * The delay of "Undo" passed: the subscription stays.
     */
    #[LiveAction]
    public function forgetSubscription(): void
    {
        $this->subscribed = null;
    }

    /**
     * The name of the list among ArticleLists, null for "Articles".
     */
    abstract public function getList(): ?string;

    abstract private function user(): ?AtProtoUser;

    abstract private function followedFromChoice(): FollowedFromChoice;
}
