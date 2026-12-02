<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Identity\Identity;
use App\AtProto\OAuth\AuthorizationServerLocator;
use App\AtProto\OAuth\Exception\OAuthError;
use App\Security\AtProtoUser;
use App\Security\AuthorizationFlow;
use App\Subscription\AccountPds;
use App\Subscription\LibraryAccess;
use App\Subscription\SubscriptionDraft;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Component\Translation\TranslatableMessage;

final class SubscriptionsController extends AbstractController
{
    use TargetPathTrait;

    /**
     * What the user typed before an approval fills the form again. A private subscription that the session still may
     * not write says why: the user refused the access.
     */
    #[Route('/subscriptions', name: 'subscriptions', methods: ['GET'])]
    public function show(Request $request, SubscriptionsPage $page, LibraryAccess $library): Response
    {
        $draft = SubscriptionDraft::take($request->getSession());
        $user = $this->getUser();
        $refused =
            null !== $draft && $draft['private'] && $user instanceof AtProtoUser && $library->isMissing($user->did);

        return $page->render(
            $draft['address'] ?? '',
            $refused ? new TranslatableMessage('subscriptions.error.private_needs_approval') : null,
            private: $draft['private'] ?? false,
        );
    }

    /**
     * The approval of the provider, asked again for the signed-in account: it comes back to "Subscriptions" through the
     * login.
     */
    #[Route('/subscriptions/reauthorize', name: 'subscriptions_reauthorize', methods: ['POST'])]
    public function reauthorize(
        Request $request,
        AccountPds $accountPds,
        AuthorizationServerLocator $serverLocator,
        AuthorizationFlow $flow,
        SubscriptionsPage $page,
    ): Response {
        $user = $this->getUser();

        if (
            !$user instanceof AtProtoUser
            || !$this->isCsrfTokenValid('reauthorize', $request->request->getString('_csrf_token'))
        ) {
            throw $this->createAccessDeniedException();
        }

        try {
            $identity = new Identity($user->did, $user->handle, $accountPds->of($user->did));
            $this->saveTargetPath(
                $request->getSession(),
                firewallName: 'main',
                uri: $this->generateUrl('subscriptions'),
            );

            return $flow->start($request, $serverLocator->forPds($identity->pds), $identity);
        } catch (AccountNotFound|OAuthError|ProviderUnreachable) {
            return $page->render(
                error: new TranslatableMessage('subscriptions.error.provider_unreachable'),
                askApproval: true,
            );
        }
    }
}
