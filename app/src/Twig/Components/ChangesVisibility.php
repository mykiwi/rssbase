<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\VisibilityChange;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;

/**
 * The visibility of each line of FeedList: private at once, public after a confirmation that shows the address. The
 * list renders again after a change, with its badges and the export of what RssBase keeps.
 */
trait ChangesVisibility
{
    /** The key of the feed whose publication waits for a confirmation, which shows its address. */
    #[LiveProp]
    public ?string $confirming = null;

    /** The translation key of what the last change says, when it did not fail. */
    #[LiveProp]
    public ?string $notice = null;

    #[LiveAction]
    public function makePrivate(#[LiveArg] string $key, VisibilityChange $visibility): void
    {
        $this->change($key, function (Subscription $subscription) use ($visibility): void {
            if (Place::Local === $visibility->makePrivate($subscription)) {
                $this->notice = new TranslatableMessage('subscriptions.private.kept_locally')->getMessage();
            }
        });
    }

    /**
     * Publishing a feed publishes its address: the line asks first. Without a key, the question closes.
     */
    #[LiveAction]
    public function confirmPublic(#[LiveArg] ?string $key = null): void
    {
        $this->confirming = $key;
        $this->notice = null;
    }

    #[LiveAction]
    public function makePublic(#[LiveArg] string $key, VisibilityChange $visibility): void
    {
        $this->change($key, static function (Subscription $subscription) use ($visibility): void {
            $visibility->makePublic($subscription);
        });
    }

    /**
     * @param \Closure(Subscription): void $change a write of the subscription that the account of the session follows
     *                                          under this key
     */
    abstract private function change(string $key, \Closure $change): void;
}
