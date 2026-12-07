<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AtProtoUser;
use App\Subscription\Subscription;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;

/**
 * The account of the screen "Edit": the signed-in user, who may write subscriptions for the forms, and the
 * subscription that it follows under the key of the page.
 *
 * @require-extends AbstractController
 */
trait EditsAsTheUser
{
    private function user(): AtProtoUser
    {
        $user = $this->getUser();

        return $user instanceof AtProtoUser ? $user : throw $this->createAccessDeniedException();
    }

    private function checkWrite(Request $request): void
    {
        $token = $request->request->getString('_csrf_token');
        if (!$this->user()->canWrite || !$this->isCsrfTokenValid(EditSubscriptionController::CSRF, $token)) {
            throw $this->createAccessDeniedException();
        }
    }

    /**
     * @param list<Subscription> $subscriptions
     */
    private function find(array $subscriptions, string $key): Subscription
    {
        return (
            array_find(
                $subscriptions,
                static fn(Subscription $subscription): bool => $subscription->key() === $key,
            ) ?? throw $this->createNotFoundException('The account does not follow this feed.')
        );
    }
}
