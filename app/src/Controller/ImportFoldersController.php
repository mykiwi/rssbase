<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\Repository\OpmlImportFolderRepository;
use App\Subscription\CategoryChange;
use App\Subscription\LibraryAccess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The choice of the folders of an imported file: the folders checked become categories of the feeds that they list
 * and that the account follows, after their categories. "Do not add" forgets the folders.
 */
final class ImportFoldersController extends AbstractController
{
    use ImportsAsTheUser;

    public const string CSRF = 'import_folders';

    #[Route('/subscriptions/import/folders', name: 'subscriptions_import_folders', methods: ['POST'])]
    public function __invoke(
        Request $request,
        OpmlImportFolderRepository $folders,
        CategoryChange $change,
        LibraryAccess $library,
    ): Response {
        $did = $this->writer($request, self::CSRF);
        $chosen = array_values(array_filter($request->request->all('folders'), \is_string(...)));

        if (!$request->request->has('decline') && [] !== $chosen) {
            try {
                $left = $change->add($folders->foldersByFeed($did, $chosen));
            } catch (AccountNotFound|ProviderUnreachable|WriteRefused) {
                $left = null;
            }

            // The feeds of the library that the session may not read are not written: the proposal waits for them.
            $error = match (true) {
                null === $left => new TranslatableMessage('subscriptions.error.not_changed'),
                0 !== $left => new TranslatableMessage('categories.error.left', ['count' => $left]),
                $library->isMissing($did) => new TranslatableMessage('import.folders.library'),
                default => null,
            };
            if (null !== $error) {
                return $this->render(
                    'subscriptions/import/folders.html.twig',
                    ['proposal' => $folders->proposalOf($did), 'chosen' => $chosen, 'error' => $error],
                    new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY),
                );
            }
        }

        $folders->forget($did);

        return $this->redirectToRoute('subscriptions', status: Response::HTTP_SEE_OTHER);
    }
}
