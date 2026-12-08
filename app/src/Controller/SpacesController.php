<?php

declare(strict_types=1);

namespace App\Controller;

use App\Admin\SpaceTrial;
use App\Admin\SpaceTrialStep;
use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Space\SpaceProbe;
use App\AtProto\Space\SpaceSupport;
use App\Security\AdminVoter;
use App\Security\AtProtoUser;
use App\Security\AuthorizationFlow;
use App\Security\SpaceAccess;
use App\Subscription\AccountPds;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Checks the library of the signed-in account against its real provider: whether the session holds the access, whether
 * the PDS serves spaces, and a round trip in the space on demand. The tokens never leave the session. A page of
 * EasyAdmin (#[AdminRoute]), as the trial shows its outcomes on it.
 */
#[IsGranted(AdminVoter::ADMIN)]
final class SpacesController extends AbstractController
{
    public function __construct(
        private readonly SpaceAccess $access,
        private readonly SpaceProbe $probe,
        private readonly AccountPds $accountPds,
        private readonly AuthorizationFlow $flow,
    ) {}

    #[AdminRoute('/spaces', name: 'spaces', options: ['methods' => 'GET'])]
    public function show(Request $request): Response
    {
        return $this->page($request, outcomes: []);
    }

    #[AdminRoute('/spaces/trial', name: 'spaces_trial', options: ['methods' => 'POST'])]
    public function trial(Request $request, SpaceTrial $trial): Response
    {
        if (!$this->isCsrfTokenValid('admin_spaces', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        return $this->page($request, $trial->run($request->getSession()));
    }

    /**
     * @param array<string, string> $outcomes
     */
    private function page(Request $request, array $outcomes): Response
    {
        $user = $this->getUser();
        $did = $user instanceof AtProtoUser ? $user->did : throw $this->createAccessDeniedException();

        try {
            $pds = $this->accountPds->of($did);
            $support = $this->probe->supportOf($pds);
        } catch (AccountNotFound|ProviderUnreachable) {
            $pds = null;
            $support = SpaceSupport::Unknown;
        }

        return $this->render('admin/spaces.html.twig', [
            'pds' => $pds,
            'support' => $support->value,
            'granted' => $this->access->isGranted($request->getSession()),
            'scope' => $this->flow->tokens($request->getSession())?->scope->value,
            'steps' => SpaceTrialStep::cases(),
            'outcomes' => $outcomes,
        ]);
    }
}
