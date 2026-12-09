<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\SqliteFiles;
use App\Controller\AdminController;
use App\Controller\SentryController;
use App\Controller\SpacesController;
use App\Feed\Refresh\RefreshDueFeedsHandler;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountRepository;
use App\Repository\ArticleRepository;
use App\Repository\FeedReadingRepository;
use App\Repository\FeedRepository;
use App\Repository\FeedStatisticsRepository;
use App\Security\AdminVoter;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Menu\UrlMenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

/**
 * The tools of the operator, in EasyAdmin: its home shows the state of RssBase in numbers, those of the gauges of Sentry
 * (App\Metrics\RecordGaugesHandler) and a few more, with the size of its SQLite files. Its menu leads to every tool: the
 * pages of AdminController, SentryController and SpacesController (#[AdminRoute]), the calls to the language model and
 * the analyses (read only), and the tools of production out of RssBase.
 */
#[AdminDashboard(
    routePath: '/admin',
    routeName: 'admin',
    allowedControllers: [
        LanguageModelCallCrudController::class,
        ArticleAnalysisCrudController::class,
    ],
)]
#[IsGranted(AdminVoter::ADMIN)]
final class AdminDashboardController extends AbstractDashboardController
{
    private const int LARGEST_CONTENTS = 20;

    /**
     * The days of the charts of the home, today included.
     */
    private const int DAYS = 30;

    // The sources of the numbers of the home, then the addresses of the tools of production.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly AccountFeedRepository $subscriptions,
        private readonly FeedRepository $feeds,
        private readonly ArticleRepository $articles,
        private readonly FeedStatisticsRepository $statistics,
        private readonly FeedReadingRepository $readings,
        private readonly SqliteFiles $files,
        private readonly ClockInterface $clock,
        #[Autowire(param: 'app.name')]
        private readonly string $appName,
        // Hosts and accounts of production, secrets of the vault (app/.env leaves them empty, and the menu leaves their
        // link out).
        #[Autowire(env: 'ADMIN_AI_QUOTA_URL')]
        private readonly string $aiQuotaUrl,
        #[Autowire(env: 'ADMIN_DEPLOYMENTS_URL')]
        private readonly string $deploymentsUrl,
        #[Autowire(env: 'ADMIN_SENTRY_URL')]
        private readonly string $sentryUrl,
    ) {}

    #[\Override]
    public function index(): Response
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
            'days' => $this->lastDays($now),
        ]);
    }

    /**
     * The new articles and the readings of each of the last days in UTC, the oldest first, a day without any at 0.
     *
     * @return list<array{day: \DateTimeImmutable, articles: int, readings: int, failed: int}>
     */
    private function lastDays(\DateTimeImmutable $now): array
    {
        $from = $now
            ->setTimezone(new \DateTimeZone('UTC'))
            ->setTime(0, 0)
            ->modify(\sprintf('-%d days', self::DAYS - 1));
        $articles = $this->statistics->articlesByDaySince($from);
        $readings = $this->readings->readingsByDaySince($from);

        $days = [];
        for ($index = 0; $index < self::DAYS; ++$index) {
            $day = $from->modify("+{$index} days");
            $key = $day->format('Y-m-d');
            $days[] = [
                'day' => $day,
                'articles' => (int) ($articles[$key] ?? 0),
                'readings' => (int) ($readings[$key]['readings'] ?? 0),
                'failed' => (int) ($readings[$key]['failed'] ?? 0),
            ];
        }

        return $days;
    }

    #[\Override]
    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle($this->appName)->setFaviconPath('favicon.svg')->renderContentMaximized();
    }

    #[\Override]
    public function configureAssets(): Assets
    {
        return Assets::new()->addAssetMapperEntry('admin');
    }

    #[\Override]
    public function configureMenuItems(): iterable
    {
        // The data-test of each link names the tool for the tests, as the menu of the pages names them.
        yield MenuItem::linkTo(self::class, t('admin.nav.stats'), 'fa-solid fa-chart-simple')->setHtmlAttribute(
            'data-test',
            'admin-stats',
        );
        yield MenuItem::linkTo(AdminController::class, t('admin.nav.accounts'), 'fa-solid fa-user-group')
            ->setAction('accounts')
            ->setHtmlAttribute('data-test', 'admin-accounts');
        yield MenuItem::linkTo(AdminController::class, t('admin.nav.feeds'), 'fa-solid fa-triangle-exclamation')
            ->setAction('feeds')
            ->setHtmlAttribute('data-test', 'admin-feeds');

        yield MenuItem::section(t('admin.nav.ai'));
        yield MenuItem::linkTo(
            LanguageModelCallCrudController::class,
            t('admin.ai.calls'),
            'fa-solid fa-robot',
        )->setHtmlAttribute('data-test', 'admin-calls');
        yield MenuItem::linkTo(
            ArticleAnalysisCrudController::class,
            t('admin.ai.analyses'),
            'fa-solid fa-tags',
        )->setHtmlAttribute('data-test', 'admin-analyses');
        yield from $this->externalTool(t('admin.ai.quota'), 'fa-solid fa-gauge-high', $this->aiQuotaUrl);

        yield MenuItem::section(t('admin.nav.operations'));
        yield MenuItem::linkTo(AdminController::class, t('admin.nav.messenger'), 'fa-solid fa-gears')
            ->setAction('messenger')
            ->setHtmlAttribute('data-test', 'admin-messenger');
        yield MenuItem::linkTo(SentryController::class, t('admin.nav.sentry'), 'fa-solid fa-bug')
            ->setAction('show')
            ->setHtmlAttribute('data-test', 'admin-sentry');
        yield MenuItem::linkTo(SpacesController::class, t('admin.nav.spaces'), 'fa-solid fa-book')
            ->setAction('show')
            ->setHtmlAttribute('data-test', 'admin-spaces');
        yield from $this->externalTool(t('admin.nav.deployments'), 'fa-solid fa-rocket', $this->deploymentsUrl);
        yield from $this->externalTool(
            t('admin.nav.sentry_issues'),
            'fa-solid fa-circle-exclamation',
            $this->sentryUrl,
        );

        yield MenuItem::section();
        // An address rather than linkToRoute(), which would open the page of the reading site in the layout of EasyAdmin.
        yield MenuItem::linkToUrl(t('admin.nav.back'), 'fa-solid fa-arrow-left', $this->generateUrl('feeds'));
    }

    /**
     * A tool out of RssBase opens in a tab of its own, as each one refuses to be framed by another site
     * (X-Frame-Options: DENY). No link when its address is empty.
     *
     * @return iterable<UrlMenuItem>
     */
    private function externalTool(TranslatableInterface $label, string $icon, string $url): iterable
    {
        if ('' !== $url) {
            yield MenuItem::linkToUrl($label, $icon, $url)->setLinkTarget('_blank')->setLinkRel('noopener noreferrer');
        }
    }
}
