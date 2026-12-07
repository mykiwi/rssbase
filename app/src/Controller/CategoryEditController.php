<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\Repository\AccountFeedCategoryRepository;
use App\Security\AtProtoUser;
use App\Subscription\CategoryChange;
use App\Subscription\CategoryName;
use App\Subscription\FollowedFeeds;
use App\Subscription\LibraryAccess;
use App\Subscription\Place;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The screen of a category: "Rename" writes the new name in every subscription that has it, "Delete" removes it from
 * them, and the feeds stay followed. A change that some subscriptions did not take says so, and doing it again
 * finishes it.
 */
final class CategoryEditController extends AbstractController
{
    public const string CSRF = 'categories';

    public function __construct(
        private readonly AccountFeedCategoryRepository $categories,
        private readonly CategoryChange $change,
        private readonly FollowedFeeds $followedFeeds,
        private readonly LibraryAccess $library,
    ) {}

    /**
     * Before the list of the category, whose name may hold a slash: "/categories/a/edit" is the screen of "a".
     */
    #[Route(
        '/categories/{name}/edit',
        name: 'categories_edit',
        requirements: ['name' => '.+'],
        methods: ['GET'],
        priority: 1,
    )]
    public function show(string $name): Response
    {
        $this->followedFeeds->of($this->user()->did);

        return $this->page($this->nameOf($name));
    }

    #[Route('/categories/{name}/rename', name: 'categories_rename', requirements: ['name' => '.+'], methods: ['POST'])]
    public function rename(Request $request, string $name): Response
    {
        $this->checkWrite($request);
        $current = $this->nameOf($name);
        $to = CategoryName::of($request->request->getString('to'));
        if (null === $to) {
            return $this->page($current, new TranslatableMessage('categories.error.empty'));
        }

        if (CategoryName::isTooLong($to)) {
            return $this->page(
                $current,
                new TranslatableMessage('categories.error.name', [
                    'max' => CategoryName::MAX_GRAPHEMES,
                ]),
                $to,
            );
        }

        try {
            $left = $this->change->rename($current, $to);
        } catch (AccountNotFound|ProviderUnreachable|WriteRefused) {
            return $this->page($current, new TranslatableMessage('subscriptions.error.not_changed'), $to);
        }

        return (
            0 === $left
                ? $this->redirectToRoute('categories_show', ['name' => $to], Response::HTTP_SEE_OTHER)
                : $this->page($current, $this->left($left), $to)
        );
    }

    #[Route('/categories/{name}/delete', name: 'categories_delete', requirements: ['name' => '.+'], methods: ['POST'])]
    public function delete(Request $request, string $name): Response
    {
        $this->checkWrite($request);
        $current = $this->nameOf($name);

        try {
            $left = $this->change->delete($current);
        } catch (AccountNotFound|ProviderUnreachable|WriteRefused) {
            return $this->page($current, new TranslatableMessage('subscriptions.error.not_changed'));
        }

        return (
            0 === $left
                ? $this->redirectToRoute('feeds', status: Response::HTTP_SEE_OTHER)
                : $this->page($current, new TranslatableMessage('categories.error.left', ['count' => $left]))
        );
    }

    /**
     * @param ?string $to the name that the user typed, which the field shows again: renaming again finishes the change
     */
    private function page(string $name, ?TranslatableMessage $error = null, ?string $to = null): Response
    {
        $did = $this->user()->did;
        $folded = CategoryName::fold($name);

        return $this->render(
            'categories/edit.html.twig',
            [
                'name' => $name,
                'to' => $to ?? $name,
                'feeds' => $this->categories->countFeeds($did, $folded),
                'public' => $this->categories->countFeeds($did, $folded, Place::Repository) > 0,
                'error' => $error,
            ],
            new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY),
        );
    }

    /**
     * Why some subscriptions kept the category: the account did not answer, or the session may not read the library,
     * which approving RssBase again gives.
     */
    private function left(int $left): TranslatableMessage
    {
        return new TranslatableMessage(
            $this->library->isMissing($this->user()->did) ? 'categories.error.library' : 'categories.error.left',
            ['count' => $left],
        );
    }

    /**
     * @return string the name of the category of the account, as its list shows it
     */
    private function nameOf(string $name): string
    {
        return (
            $this->categories->nameOf(
                $this->user()->did,
                CategoryName::fold($name),
            ) ?? throw $this->createNotFoundException('No feed of the account has this category.')
        );
    }

    private function checkWrite(Request $request): void
    {
        if (
            !$this->user()->canWrite
            || !$this->isCsrfTokenValid(self::CSRF, $request->request->getString('_csrf_token'))
        ) {
            throw $this->createAccessDeniedException();
        }
    }

    private function user(): AtProtoUser
    {
        $user = $this->getUser();

        return $user instanceof AtProtoUser ? $user : throw $this->createAccessDeniedException();
    }
}
