<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AtProtoUser;
use App\Subscription\Place;
use App\Subscription\Store\Stores;
use App\Subscription\SubscriptionsOpml;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The private subscriptions that RssBase keeps for the account, as OPML: the user does not depend on RssBase for them.
 * The addresses may hold secrets: no cache keeps the file.
 */
final class ExportController extends AbstractController
{
    #[Route('/subscriptions/kept.opml', name: 'subscriptions_export', methods: ['GET'])]
    public function __invoke(Stores $stores, ClockInterface $clock, TranslatorInterface $translator): Response
    {
        $user = $this->getUser();
        if (!$user instanceof AtProtoUser) {
            throw $this->createAccessDeniedException();
        }

        $kept = $stores->of(Place::Local)->of($user->did);
        if ([] === $kept) {
            throw $this->createNotFoundException('RssBase keeps no subscription for the account.');
        }

        return new Response(
            SubscriptionsOpml::of($kept, $translator->trans('subscriptions.export.title'), $clock->now()),
            headers: [
                'Content-Type' => 'text/x-opml; charset=UTF-8',
                'Content-Disposition' => HeaderUtils::makeDisposition(
                    HeaderUtils::DISPOSITION_ATTACHMENT,
                    filename: 'rssbase-private-subscriptions.opml',
                ),
                'Cache-Control' => 'no-store, private',
            ],
        );
    }
}
