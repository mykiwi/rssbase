<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Security\AtProtoUser;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\LibraryState;
use App\Subscription\Place;
use App\Subscription\Subscription;
use App\Subscription\Subscriptions;
use App\Subscription\VisibilityChange;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The visibility of one subscription of "Subscriptions": its mark, and the button that changes it. Making a
 * subscription public asks for a confirmation that shows the address, which may hold a secret.
 */
#[AsLiveComponent]
final class SubscriptionVisibility
{
    use DefaultActionTrait;

    #[LiveProp(updateFromParent: true)]
    public string $feedKey = '';

    #[LiveProp(updateFromParent: true)]
    public string $title = '';

    #[LiveProp(updateFromParent: true)]
    public string $address = '';

    #[LiveProp(updateFromParent: true)]
    public bool $private = false;

    #[LiveProp]
    public bool $confirming = false;

    /** The translation key of what the last action says. */
    #[LiveProp]
    public ?string $message = null;

    /** The last action needs an approval of the provider. */
    #[LiveProp]
    public bool $askApproval = false;

    public function __construct(
        private readonly Subscriptions $subscriptions,
        private readonly VisibilityChange $change,
        private readonly Security $security,
    ) {}

    #[LiveAction]
    public function makePrivate(): void
    {
        $this->act(function (Subscription $subscription): void {
            $place = $this->change->makePrivate($subscription);
            $this->private = true;
            $this->message = Place::Local === $place
                ? new TranslatableMessage('subscriptions.private.kept_locally')->getMessage()
                : null;
        });
    }

    #[LiveAction]
    public function askPublic(): void
    {
        $this->confirming = true;
        $this->message = null;
    }

    #[LiveAction]
    public function makePublic(): void
    {
        $this->act(function (Subscription $subscription): void {
            $this->change->makePublic($subscription);
            $this->private = false;
        });
    }

    #[LiveAction]
    public function cancel(): void
    {
        $this->confirming = false;
    }

    /**
     * @param \Closure(Subscription): void $change
     */
    private function act(\Closure $change): void
    {
        $this->confirming = false;
        $this->message = null;
        $this->askApproval = false;
        $user = $this->security->getUser();

        try {
            $subscription = $user instanceof AtProtoUser && $user->canWrite
                ? array_find(
                    $this->subscriptions->of($user->did)->subscriptions,
                    fn(Subscription $known): bool => $known->key() === $this->feedKey,
                )
                : null;

            if (null !== $subscription) {
                $change($subscription);
            }
        } catch (PrivateUnavailable $exception) {
            $this->askApproval = LibraryState::NotGranted === $exception->state;
            $this->message = new TranslatableMessage(
                $this->askApproval
                    ? 'subscriptions.error.private_needs_approval'
                    : 'subscriptions.error.private_unknown',
            )->getMessage();
        } catch (WriteRefused|SpaceRefused) {
            $this->askApproval = true;
            $this->message = new TranslatableMessage('subscriptions.error.write_refused')->getMessage();
        } catch (AccountNotFound|ProviderUnreachable) {
            $this->message = new TranslatableMessage('subscriptions.error.not_changed')->getMessage();
        }
    }
}
