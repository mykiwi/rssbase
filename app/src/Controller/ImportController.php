<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\Repository\OpmlImportFolderRepository;
use App\Subscription\Import\Deposit;
use App\Subscription\Import\ImportApproval;
use App\Subscription\Import\Imports;
use App\Subscription\Import\ImportState;
use App\Subscription\Import\UploadedOpml;
use App\Subscription\LibraryAccess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The OPML file sent from "Subscriptions", then the page of its import: the review of its new feeds, or their import.
 */
final class ImportController extends AbstractController
{
    use ImportsAsTheUser;

    public function __construct(
        private readonly Imports $imports,
        private readonly SubscriptionsPage $page,
    ) {}

    #[Route('/subscriptions/import', name: 'subscriptions_import_upload', methods: ['POST'])]
    public function upload(Request $request): Response
    {
        // Beyond post_max_size, PHP empties the whole request, the token of the form included: it says nothing else.
        if (
            [] === $request->request->all()
            && [] === $request->files->all()
            && $request->server->getInt('CONTENT_LENGTH') > 0
        ) {
            return $this->failure(new TranslatableMessage('import.error.too_large'));
        }

        $did = $this->writer($request, csrfId: 'import');
        $content = UploadedOpml::contentOf($request->files->get('file'));
        if (null === $content) {
            return $this->failure(new TranslatableMessage('import.error.too_large'));
        }

        try {
            $deposit = $this->imports->deposit($did, $content);
        } catch (AccountNotFound|ProviderUnreachable) {
            return $this->failure(new TranslatableMessage('import.error.pds_unreachable'));
        }

        return match ($deposit) {
            Deposit::Reviewed, Deposit::Running, Deposit::FoldersOnly => $this->redirectToRoute(
                'subscriptions_import',
                status: Response::HTTP_SEE_OTHER,
            ),
            Deposit::NotOpml => $this->failure(new TranslatableMessage('import.error.not_opml')),
            Deposit::NoFeed => $this->failure(new TranslatableMessage('import.error.no_feed')),
            Deposit::AllFollowed => $this->failure(new TranslatableMessage('import.error.all_followed')),
            Deposit::TooMany => $this->failure(new TranslatableMessage('import.error.too_many')),
        };
    }

    /**
     * A review that comes back from the provider without the library says so: the user may make its private feeds
     * public, or ignore them.
     */
    #[Route('/subscriptions/import', name: 'subscriptions_import', methods: ['GET'])]
    public function show(
        Request $request,
        LibraryAccess $library,
        ImportReviewPage $review,
        OpmlImportFolderRepository $folders,
    ): Response {
        $did = $this->user()->did;
        $asked = ImportApproval::take($request->getSession());

        return match ($this->imports->stateOf($did)) {
            ImportState::Review => $review->render(
                $did,
                $asked && $this->imports->needsLibrary($did) && $library->isMissing($did)
                    ? new TranslatableMessage('import.error.private_needs_approval')
                    : null,
            ),
            ImportState::Running => $this->render('subscriptions/import/progress.html.twig'),
            // Its page summed it up on "Articles" as it ended: the folders of its file wait for the choice.
            ImportState::Done => $this->foldersOrSubscriptions($folders->proposalOf($did)),
            null => $this->redirectToRoute('subscriptions'),
        };
    }

    /**
     * @param list<array{folder: string, feeds: int, public: int}> $proposal
     */
    private function foldersOrSubscriptions(array $proposal): Response
    {
        return (
            [] === $proposal
                ? $this->redirectToRoute('subscriptions')
                : $this->render('subscriptions/import/folders.html.twig', [
                    'proposal' => $proposal,
                    'chosen' => null,
                    'error' => null,
                ])
        );
    }

    private function failure(TranslatableMessage $message): Response
    {
        return $this->page->renderImportFailure($message);
    }
}
