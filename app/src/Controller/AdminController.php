<?php

declare(strict_types=1);

namespace App\Controller;

use App\Admin\AccountList;
use App\Admin\FailingFeedList;
use App\Admin\SqliteFiles;
use App\Feed\Refresh\RefreshDueFeedsHandler;
use App\Feed\Statistics\ReadingHistory;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Repository\ArticleRepository;
use App\Repository\FeedReadingRepository;
use App\Repository\FeedRepository;
use App\Security\AdminVoter;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

/**
 * The home of the tools of the operator: the state of RssBase in numbers, those of the gauges of Sentry
 * (App\Metrics\RecordGaugesHandler) and a few more, with the size of its SQLite files, then the accounts, the failing
 * feeds and the dashboard of the workers under the menu of the tools.
 */
#[Route('/admin')]
#[IsGranted(AdminVoter::ADMIN)]
final class AdminController extends AbstractController
{
    private const int LARGEST_CONTENTS = 20;
    private const int ACCOUNTS_PER_PAGE = 50;
    private const int FEEDS_PER_PAGE = 50;
    private const int OUTAGES = 5;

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
        $contents = $this->files->articleContents(largest: self::LARGEST_CONTENTS);

        return $this->render('admin/stats.html.twig', [
            'accounts' => $this->accounts->countSignedInAndSeen($now, $readerSince),
            'subscriptions' => $this->subscriptions->countByPlace(),
            'feeds' => $this->feeds->count(),
            'read_feeds' => $this->feeds->countReadByState($readerSince),
            'articles' => $this->articles->count(),
            'databases' => $this->files->databases(),
            'article_contents' => $contents,
            'largest_sites' => $this->feeds->findSitesByKey(array_map(strval(...), array_keys($contents['largest']))),
            'absence_days' => RefreshDueFeedsHandler::ABSENCE_DAYS,
        ]);
    }

    /**
     * The accounts, a page at a time, with their public subscriptions.
     */
    #[Route('/accounts', name: 'admin_accounts', methods: ['GET'])]
    public function accounts(AccountList $list, #[MapQueryParameter] ?int $before = null): Response
    {
        // One more than a page: whether a next page exists.
        $accounts = $list->page($before, self::ACCOUNTS_PER_PAGE + 1);
        $next = \count($accounts) > self::ACCOUNTS_PER_PAGE ? $accounts[self::ACCOUNTS_PER_PAGE - 1]['id'] : null;
        $accounts = \array_slice($accounts, offset: 0, length: self::ACCOUNTS_PER_PAGE);

        return $this->render('admin/accounts.html.twig', [
            'accounts' => $accounts,
            'public_feeds' => $list->publicFeedsOf(array_column($accounts, 'id')),
            'next' => $next,
        ]);
    }

    /**
     * The feeds whose last reading failed, the most followed first, a page at a time.
     */
    #[Route('/feeds', name: 'admin_feeds', methods: ['GET'])]
    public function feeds(FailingFeedList $list, #[MapQueryParameter] int $page = 1): Response
    {
        // Bounded: the offset of a page beyond the last one would overflow an integer.
        $page = min(max(1, $page), intdiv(\PHP_INT_MAX, self::FEEDS_PER_PAGE));
        $readerSince = $this->clock->now()->modify(\sprintf('-%d days', RefreshDueFeedsHandler::ABSENCE_DAYS));
        // One more than a page: whether a next page exists.
        $feeds = $list->page($readerSince, ($page - 1) * self::FEEDS_PER_PAGE, self::FEEDS_PER_PAGE + 1);

        return $this->render('admin/feeds.html.twig', [
            'feeds' => \array_slice($feeds, offset: 0, length: self::FEEDS_PER_PAGE),
            'next' => \count($feeds) > self::FEEDS_PER_PAGE ? $page + 1 : null,
            'absence_days' => RefreshDueFeedsHandler::ABSENCE_DAYS,
        ]);
    }

    /**
     * The history of the readings of a feed over the last 12 months, followed by the administrator or not, without its
     * articles.
     */
    #[Route('/feeds/{key}', name: 'admin_feed', methods: ['GET'])]
    public function feed(string $key, FeedReadingRepository $readings, Request $request): Response
    {
        $feed = $this->feeds->findOneByKey($key) ?? throw $this->createNotFoundException();
        $failing = $readings->findFailing($key);
        $history = ReadingHistory::of($readings->days($key), null !== $failing, $this->clock->now());

        return $this->render('admin/feed.html.twig', [
            'feed' => $feed,
            'failing' => $failing,
            'calendar' => $history?->calendar(null, $request->getLocale()),
            'outages' => $history?->outages(null, self::OUTAGES) ?? [],
        ]);
    }

    /**
     * The dashboard of the workers in a frame: its pages have a layout of their own (MessengerMonitorController).
     */
    #[Route('/messenger', name: 'admin_messenger', methods: ['GET'])]
    public function messenger(): Response
    {
        return $this->render('admin/frame.html.twig', [
            'page_title' => t('admin.messenger.page_title'),
            'frame_src' => $this->generateUrl('zenstruck_messenger_monitor_dashboard'),
            'frame_title' => t('admin.messenger.frame'),
            'frame_test' => 'messenger-frame',
        ]);
    }

    /**
     * The calls to the language model and the analyses of the articles in a frame: EasyAdmin gives their pages
     * (Admin\AiDashboardController).
     */
    #[Route('/ai', name: 'admin_ai', methods: ['GET'])]
    public function ai(): Response
    {
        return $this->render('admin/frame.html.twig', [
            'page_title' => t('admin.ai.page_title'),
            // The list of the calls itself, rather than the dashboard that redirects to it.
            'frame_src' => $this->generateUrl('admin_ai_data_language_model_call_index'),
            'frame_title' => t('admin.ai.frame'),
            'frame_test' => 'ai-frame',
        ]);
    }
}
