<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Identity;
use App\AtProto\OAuth\AuthorizationServerLocator;
use App\AtProto\OAuth\Exception\OAuthError;
use App\Security\AuthorizationFlow;
use App\Subscription\AccountPds;
use App\Subscription\Exception\PrivateUnavailable;
use App\Subscription\Import\ImportApproval;
use App\Subscription\Import\ImportChoice;
use App\Subscription\Import\Imports;
use App\Subscription\LibraryAccess;
use App\Subscription\LibraryState;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The validation of the review: the choices are kept, then the import starts. A review that holds a private feed
 * needs the library of the account, or RssBase when the provider serves no spaces: without the access, nothing starts
 * and the provider is asked first, as SubscriptionsController::reauthorize() does.
 */
final class StartImportController extends AbstractController
{
    use ImportsAsTheUser;
    use TargetPathTrait;

    public function __construct(
        private readonly Imports $imports,
        private readonly ImportReviewPage $review,
        private readonly AccountPds $accountPds,
        private readonly AuthorizationServerLocator $servers,
        private readonly AuthorizationFlow $flow,
    ) {}

    #[Route('/subscriptions/import/start', name: 'subscriptions_import_start', methods: ['POST'])]
    public function __invoke(Request $request, LibraryAccess $library): Response
    {
        $did = $this->writer($request, csrfId: 'import_start');
        $choices = ImportChoice::byLine($request->request->all('choice'));
        if (!$this->imports->choose($did, $request->request->getInt('import'), $choices)) {
            return $this->review->render($did, new TranslatableMessage('import.error.review_changed'));
        }

        if ($this->imports->needsLibrary($did)) {
            try {
                $library->privatePlaceOf($did);
            } catch (PrivateUnavailable $exception) {
                return LibraryState::NotGranted === $exception->state
                    ? $this->askApproval($request)
                    : $this->review->render($did, new TranslatableMessage('import.error.private_unknown'));
            } catch (AccountNotFound|ProviderUnreachable) {
                return $this->review->render($did, new TranslatableMessage('import.error.pds_unreachable'));
            }
        }

        $this->imports->start($did);

        return $this->redirectToRoute('subscriptions_import', status: Response::HTTP_SEE_OTHER);
    }

    private function askApproval(Request $request): Response
    {
        $user = $this->user();

        try {
            $identity = new Identity($user->did, $user->handle, $this->accountPds->of($user->did));
            $this->saveTargetPath(
                $request->getSession(),
                firewallName: 'main',
                uri: $this->generateUrl('subscriptions_import'),
            );
            ImportApproval::ask($request->getSession());

            return $this->flow->start($request, $this->servers->forPds($identity->pds), $identity);
        } catch (AccountNotFound|OAuthError|ProviderUnreachable) {
            return $this->review->render($user->did, new TranslatableMessage('import.error.provider_unreachable'));
        }
    }
}
