<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

use function Symfony\Component\Translation\t;

/**
 * The calls to the language model and the analyses of the articles, to browse and search with EasyAdmin, in the frame
 * of the page "AI data" of the administration (AdminController::ai). The pages read the rows and write none. The rule
 * of access_control on /admin keeps them to the accounts of ADMIN_DIDS.
 */
#[AdminDashboard(
    routePath: '/admin/ai/data',
    routeName: 'admin_ai_data',
    allowedControllers: [
        LanguageModelCallCrudController::class,
        ArticleAnalysisCrudController::class,
    ],
)]
final class AiDashboardController extends AbstractDashboardController
{
    #[\Override]
    public function index(): Response
    {
        return $this->redirectToRoute('admin_ai_data_language_model_call_index');
    }

    #[\Override]
    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('RssBase')->renderContentMaximized();
    }

    #[\Override]
    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkTo(LanguageModelCallCrudController::class, t('admin.ai.calls'));
        yield MenuItem::linkTo(ArticleAnalysisCrudController::class, t('admin.ai.analyses'));
    }
}
