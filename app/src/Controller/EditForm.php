<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Feed\FeedTitle;
use App\Subscription\Categories;
use App\Subscription\CategoryName;
use App\Subscription\Edit;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\LibraryState;
use App\Subscription\Subscription;
use App\Subscription\Visibility;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

/**
 * The form of the screen "Edit": what it shows, what it reads, and why a change was not written.
 */
final readonly class EditForm
{
    public function __construct(
        private Environment $twig,
    ) {}

    /**
     * @param list<Subscription> $subscriptions all the subscriptions of the account, whose categories the field suggests
     * @param ?Request           $request       the form sent, whose values the page shows again
     * @param ?Edit              $confirm       the change that makes the subscription public, which waits for a
     *                                          confirmation
     */
    public function render(
        Subscription $subscription,
        array $subscriptions,
        ?Request $request = null,
        ?TranslatableMessage $error = null,
        ?Edit $confirm = null,
    ): Response {
        $form = null === $request
            ? [
                'title' => $subscription->customTitle ?? '',
                'address' => $subscription->feed->value,
                'categories' => $subscription->categories->names(),
                'private' => $subscription->copies->place()->isPrivate(),
            ]
            : [
                'title' => $request->request->getString('title'),
                'address' => $request->request->getString('address', $subscription->feed->value),
                'categories' => array_values(array_filter($request->request->all('categories'), \is_string(...))),
                'private' => self::visibilityOf($request) === Visibility::Private,
            ];

        return new Response(
            $this->twig->render('feeds/edit.html.twig', [
                'subscription' => $subscription,
                'form' => $form,
                'suggestions' => self::suggestions($subscriptions),
                'error' => $error,
                'confirm' => $confirm,
                'unavailable' => false,
            ]),
            match ($error?->getMessage()) {
                null => Response::HTTP_OK,
                'subscriptions.error.too_many_lookups' => Response::HTTP_TOO_MANY_REQUESTS,
                default => Response::HTTP_UNPROCESSABLE_ENTITY,
            },
        );
    }

    /**
     * The PDS of the account does not answer: the subscription cannot be read, nor changed.
     */
    public function unavailable(): Response
    {
        return new Response($this->twig->render('feeds/edit.html.twig', [
            'unavailable' => true,
        ]), Response::HTTP_SERVICE_UNAVAILABLE);
    }

    /**
     * A category typed again with another case takes the spelling that the account uses already.
     *
     * @param list<Subscription> $subscriptions
     *
     * @return Edit|TranslatableMessage the message that says why the form is refused
     */
    public function read(Request $request, array $subscriptions): Edit|TranslatableMessage
    {
        $spellings = self::spellings($subscriptions);
        $names = [];
        foreach (array_filter($request->request->all('categories'), \is_string(...)) as $typed) {
            $name = CategoryName::of($typed);
            if (null === $name) {
                continue;
            }

            if (CategoryName::isTooLong($name)) {
                return new TranslatableMessage('edit.error.category_too_long', ['max' => CategoryName::MAX_GRAPHEMES]);
            }

            $folded = CategoryName::fold($name);
            $names[$folded] ??= $spellings[$folded] ?? $name;
        }

        if (\count($names) > Categories::MAX) {
            return new TranslatableMessage('edit.error.too_many_categories', ['max' => Categories::MAX]);
        }

        return new Edit(
            FeedTitle::of($request->request->getString('title')),
            Categories::of(array_values($names)),
            self::visibilityOf($request),
        );
    }

    public static function failure(
        AccountNotFound|PrivateUnavailable|ProviderUnreachable|SpaceRefused|WriteRefused $exception,
    ): TranslatableMessage {
        return new TranslatableMessage(match (true) {
            $exception instanceof PrivateUnavailable => LibraryState::NotGranted === $exception->state
                ? 'subscriptions.error.private_needs_approval'
                : 'subscriptions.error.private_unknown',
            $exception instanceof WriteRefused,
            $exception instanceof SpaceRefused,
                => 'subscriptions.error.write_refused',
            default => 'subscriptions.error.not_changed',
        });
    }

    private static function visibilityOf(Request $request): Visibility
    {
        return 'private' === $request->request->getString('visibility') ? Visibility::Private : Visibility::Public;
    }

    /**
     * @param list<Subscription> $subscriptions
     *
     * @return array<string, string> the spelling of each category of the account, by its folded form: the one of its
     *                               oldest subscription
     */
    private static function spellings(array $subscriptions): array
    {
        usort($subscriptions, static fn(Subscription $a, Subscription $b): int => $a->createdAt <=> $b->createdAt);
        $spellings = [];
        foreach ($subscriptions as $subscription) {
            foreach ($subscription->categories->names() as $name) {
                $spellings[CategoryName::fold($name)] ??= $name;
            }
        }

        return $spellings;
    }

    /**
     * @param list<Subscription> $subscriptions
     *
     * @return list<string> the categories of the account, in alphabetical order
     */
    private static function suggestions(array $subscriptions): array
    {
        $names = array_values(self::spellings($subscriptions));
        new \Collator('root')->sort($names);

        return array_values($names);
    }
}
