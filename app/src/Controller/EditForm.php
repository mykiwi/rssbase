<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Space\Exception\SpaceRefused;
use App\Feed\FeedAddress;
use App\Feed\FeedCandidate;
use App\Feed\FeedTitle;
use App\Repository\FeedReadingRepository;
use App\Subscription\Categories;
use App\Subscription\CategoryName;
use App\Subscription\CategorySpellings;
use App\Subscription\Edit;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\LibraryState;
use App\Subscription\Subscription;
use App\Subscription\Suggestion\SuggestionAccess;
use App\Subscription\Visibility;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

/**
 * The form of the screen "Edit": what it shows, what it reads, and why a change was not written.
 */
// A method for each state of the screen: the form, the new address found, the proposal of a merge, the choice between
// the feeds of a site, the confirmation of a publication and the account that does not answer.
// @mago-expect lint:too-many-methods
final readonly class EditForm
{
    public function __construct(
        private Environment $twig,
        private FeedReadingRepository $readings,
        private SuggestionAccess $suggestions,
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
            ? self::formOf($subscription, $subscription->feed)
            : [
                'title' => $request->request->getString('title'),
                'address' => $request->request->getString('address', $subscription->feed->value),
                'categories' => array_values(array_filter($request->request->all('categories'), \is_string(...))),
                'private' => self::visibilityOf($request) === Visibility::Private,
                'merging' => self::merging($request, $subscriptions),
            ];

        return $this->page($subscription, $subscriptions, $form, $error, $confirm);
    }

    /**
     * "Use": the form of the subscription with the new address that the search of the site of its feed found, read on
     * the feed. Without one, the form keeps the address of the subscription.
     *
     * @param list<Subscription> $subscriptions
     */
    public function suggest(Subscription $subscription, array $subscriptions): Response
    {
        $address = $this->readings->findFailing($subscription->key())->suggestion ?? $subscription->feed;

        return $this->page($subscription, $subscriptions, self::formOf($subscription, $address));
    }

    /**
     * The address leads to another feed that the account follows: the form proposes the subscription that would remain
     * at that address, with the title of this one, the categories of both and the most private visibility. Nothing is
     * written before the form is sent again.
     *
     * @param list<Subscription> $subscriptions
     */
    public function merge(
        Subscription $subscription,
        array $subscriptions,
        Edit $edit,
        Subscription $followed,
    ): Response {
        return $this->page($subscription, $subscriptions, [
            'title' => $edit->customTitle ?? '',
            'address' => $followed->feed->value,
            'categories' => $edit->categories->union($followed->categories),
            'private' => Visibility::Private === $edit->visibility || $followed->copies->place()->isPrivate(),
            'merging' => $followed,
        ]);
    }

    /**
     * The feeds of the site of a new address, among which the user chooses: the other changes of the form wait in it.
     *
     * @param list<FeedCandidate> $candidates
     */
    public function choose(Subscription $subscription, string $typed, array $candidates, Request $request): Response
    {
        return new Response($this->twig->render('feeds/edit_choose.html.twig', [
            'subscription' => $subscription,
            'typed' => $typed,
            'candidates' => $candidates,
            'request' => $request->request->all(),
        ]));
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
        $spellings = CategorySpellings::of($subscriptions);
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

    /**
     * @param list<Subscription>                                                                                         $subscriptions
     * @param array{title: string, address: string, categories: list<string>, private: bool, merging: ?Subscription} $form
     */
    private function page(
        Subscription $subscription,
        array $subscriptions,
        array $form,
        ?TranslatableMessage $error = null,
        ?Edit $confirm = null,
    ): Response {
        return new Response(
            $this->twig->render('feeds/edit.html.twig', [
                'subscription' => $subscription,
                'form' => $form,
                'categories' => CategorySpellings::used($subscriptions),
                // On the proposal of a merge, the suggestions are those of the subscription that remains.
                'suggestsFor' => $this->suggestions->feedOf($form['merging'] ?? $subscription),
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
     * @return array{title: string, address: string, categories: list<string>, private: bool, merging: null}
     */
    private static function formOf(Subscription $subscription, FeedAddress $address): array
    {
        return [
            'title' => $subscription->customTitle ?? '',
            'address' => $address->value,
            'categories' => $subscription->categories->names(),
            'private' => $subscription->copies->place()->isPrivate(),
            'merging' => null,
        ];
    }

    /**
     * The subscription into which the form sent merges this one, which the page names again when it shows the form:
     * only while the address of the form names its feed, as another address gets a proposal of its own.
     *
     * @param list<Subscription> $subscriptions
     */
    private static function merging(Request $request, array $subscriptions): ?Subscription
    {
        $key = $request->request->getString('merge');
        $address = FeedAddress::tryFrom(trim($request->request->getString('address')));

        return $address?->recordKey() === $key
            ? array_find($subscriptions, static fn(Subscription $followed): bool => $followed->key() === $key)
            : null;
    }

    private static function visibilityOf(Request $request): Visibility
    {
        return 'private' === $request->request->getString('visibility') ? Visibility::Private : Visibility::Public;
    }
}
