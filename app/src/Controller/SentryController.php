<?php

declare(strict_types=1);

namespace App\Controller;

use App\Admin\FailForSentry;
use App\Admin\SentryTest;
use App\Admin\SentryTestException;
use App\Security\AdminVoter;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Psr\Log\LoggerInterface;
use Sentry\State\HubInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Triggers failures on demand, to check that they arrive in Sentry with the version of the application. Each failure
 * is a form, so that opening or reloading the page triggers nothing. The page is a page of EasyAdmin (#[AdminRoute]);
 * the forms post to plain routes, which come back to it.
 */
#[Route('/admin/sentry')]
#[IsGranted(AdminVoter::ADMIN)]
final class SentryController extends AbstractController
{
    private const string FLASH = 'admin_sentry';

    #[AdminRoute('/sentry', name: 'sentry', options: ['methods' => 'GET'])]
    public function show(HubInterface $hub): Response
    {
        $options = $hub->getClient()?->getOptions();

        return $this->render('admin/sentry.html.twig', [
            'active' => null !== $options?->getDsn(),
            'release' => $options?->getRelease(),
            'flash' => self::FLASH,
        ]);
    }

    #[Route('/exception', name: 'admin_sentry_exception', methods: ['POST'])]
    public function exception(Request $request): never
    {
        $this->checkToken($request);

        throw new SentryTestException(SentryTest::Exception);
    }

    #[Route('/worker', name: 'admin_sentry_worker', methods: ['POST'])]
    public function worker(Request $request, MessageBusInterface $bus): RedirectResponse
    {
        $this->checkToken($request);
        $bus->dispatch(new FailForSentry());

        return $this->backToThePage(SentryTest::Worker);
    }

    #[Route('/log', name: 'admin_sentry_log', methods: ['POST'])]
    public function log(Request $request, LoggerInterface $logger): RedirectResponse
    {
        $this->checkToken($request);
        $logger->error(SentryTest::Log->message());

        return $this->backToThePage(SentryTest::Log);
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('admin_sentry', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function backToThePage(SentryTest $test): RedirectResponse
    {
        $this->addFlash(self::FLASH, $test->value);

        return $this->redirectToRoute('admin_sentry');
    }
}
