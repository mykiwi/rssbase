<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ArticleAnalysisRepository;
use App\Security\AdminVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The button of the screen "Edit" of a feed that turns on or off the analysis of its new articles by a language model
 * (App\Twig\Components\FeedAnalysisSwitch), as app:feed:analysis does. For the accounts of ADMIN_DIDS only, until the
 * readers choose it for their subscriptions.
 */
#[IsGranted(AdminVoter::ADMIN)]
final class FeedAnalysisController extends AbstractController
{
    public const string CSRF = 'feed_analysis';

    public function __construct(
        private readonly ArticleAnalysisRepository $analyses,
    ) {}

    #[Route(
        '/feeds/{key}/analysis',
        name: 'feeds_analysis',
        requirements: ['key' => '[a-z2-7]{52}'],
        methods: ['POST'],
    )]
    public function turn(Request $request, string $key): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF, $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->analyses->turnAnalysis($key, $request->request->getBoolean('on'))) {
            throw $this->createNotFoundException('RssBase does not know this feed.');
        }

        return $this->redirectToRoute('feeds_edit', ['key' => $key], Response::HTTP_SEE_OTHER);
    }
}
