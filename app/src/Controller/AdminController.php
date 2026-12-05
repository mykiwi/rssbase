<?php

declare(strict_types=1);

namespace App\Controller;

use App\Admin\SqliteFiles;
use App\Feed\Refresh\RefreshDueFeedsHandler;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Repository\ArticleRepository;
use App\Repository\FeedRepository;
use App\Security\AdminVoter;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The home of the tools of the operator: the state of RssBase in numbers, those of the gauges of Sentry
 * (App\Metrics\RecordGaugesHandler) and a few more, with the size of its SQLite files, then the dashboard of the workers
 * under the menu of the tools.
 */
#[Route('/admin')]
#[IsGranted(AdminVoter::ADMIN)]
final class AdminController extends AbstractController
{
    // One source for each part of the page: a service that would gather them would only move the list.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly AccountFeedRepository $subscriptions,
        private readonly FeedRepository $feeds,
        private readonly ArticleRepository $articles,
        private readonly SqliteFiles $files,
        private readonly ClockInterface $clock,
    ) {}

    #[Route('', name: 'admin', methods: ['GET'])]
    public function stats(): Response
    {
        $now = $this->clock->now();
        $readerSince = $now->modify(\sprintf('-%d days', RefreshDueFeedsHandler::ABSENCE_DAYS));

        return $this->render('admin/stats.html.twig', [
            'accounts' => $this->accounts->countSignedInAndSeen($now, $readerSince),
            'subscriptions' => $this->subscriptions->countByPlace(),
            'feeds' => $this->feeds->count(),
            'read_feeds' => $this->feeds->countReadByState($readerSince),
            'articles' => $this->articles->count(),
            'databases' => $this->files->databases(),
            'article_contents' => $this->files->articleContents(),
            'absence_days' => RefreshDueFeedsHandler::ABSENCE_DAYS,
        ]);
    }

    /**
     * The dashboard of the workers in a frame: its pages have a layout of their own (MessengerMonitorController).
     */
    #[Route('/messenger', name: 'admin_messenger', methods: ['GET'])]
    public function messenger(): Response
    {
        return $this->render('admin/messenger.html.twig');
    }
}
