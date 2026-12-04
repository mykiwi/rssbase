<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Did;
use App\Security\AtProtoUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;

/**
 * The account that imports a file: the signed-in user, who may write subscriptions for the forms.
 *
 * @require-extends AbstractController
 */
trait ImportsAsTheUser
{
    private function user(): AtProtoUser
    {
        $user = $this->getUser();

        return $user instanceof AtProtoUser ? $user : throw $this->createAccessDeniedException();
    }

    private function writer(Request $request, string $csrfId): Did
    {
        $user = $this->user();
        if (!$user->canWrite || !$this->isCsrfTokenValid($csrfId, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        return $user->did;
    }
}
