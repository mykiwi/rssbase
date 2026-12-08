<?php

declare(strict_types=1);

namespace App\Controller;

use App\Admin\AccountList;
use App\Admin\FailingFeedList;
use App\Feed\Refresh\RefreshDueFeedsHandler;
use App\Feed\Statistics\ReadingHistory;
use App\Repository\FeedReadingRepository;
use App\Repository\FeedRepository;
use App\Security\AdminVoter;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The accounts, the failing feeds and the history of the readings of a feed, and the dashboard of the workers, as pages
 * of EasyAdmin (Admin\AdminDashboardController leads to them): #[AdminRoute] gives them its layout and its menu, under
 * /admin.
 */
#[IsGranted(AdminVoter::ADMIN)]
final class AdminController extends AbstractController
{
    private const int ACCOUNTS_PER_PAGE = 50;
    private const int FEEDS_PER_PAGE = 50;
    private const int OUTAGES = 5;

    public function __construct(
        private readonly FeedRepository $feeds,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * The accounts, a page at a time, with their public subscriptions.
     */
    #[AdminRoute('/accounts', name: 'accounts', options: ['methods' => 'GET'])]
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
    #[AdminRoute('/feeds', name: 'feeds', options: ['methods' => 'GET'])]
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
    #[AdminRoute('/feeds/{key}', name: 'feed', options: ['methods' => 'GET'])]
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
    #[AdminRoute('/messenger', name: 'messenger', options: ['methods' => 'GET'])]
    public function messenger(): Response
    {
        return $this->render('admin/messenger.html.twig');
    }
}
