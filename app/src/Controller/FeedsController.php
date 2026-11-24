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
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;

final class FeedsController extends AbstractController
{
    #[Route('/feeds', name: 'feeds', methods: ['GET'])]
    public function show(FeedsPage $page): Response
    {
        return $page->render();
    }

    /**
     * The approval of the provider, asked again for the signed-in account: it comes back to "My feeds" through the
     * login, which imports its subscriptions of Skyreader if it has none in RssBase.
     */
    #[Route('/feeds/reauthorize', name: 'feeds_reauthorize', methods: ['POST'])]
    public function reauthorize(
        Request $request,
        AccountPds $accountPds,
        AuthorizationServerLocator $serverLocator,
        AuthorizationFlow $flow,
        FeedsPage $page,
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

            return $flow->start($request, $serverLocator->forPds($identity->pds), $identity);
        } catch (AccountNotFound|OAuthError|ProviderUnreachable) {
            return $page->render(error: new TranslatableMessage('feeds.error.provider_unreachable'), askApproval: true);
        }
    }
}
