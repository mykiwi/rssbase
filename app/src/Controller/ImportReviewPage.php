<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Identity\Did;
use App\Subscription\Import\ImportChoice;
use App\Subscription\Import\Imports;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

/**
 * The review of an import, which its validation renders again on a failure, with the choices kept.
 */
final readonly class ImportReviewPage
{
    public function __construct(
        private Imports $imports,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
    ) {}

    /**
     * @param ?TranslatableMessage $error the message that says why nothing started
     */
    public function render(Did $did, ?TranslatableMessage $error = null): Response
    {
        $review = $this->imports->review($did);
        if (null === $review) {
            return new RedirectResponse($this->urls->generate('subscriptions_import'), Response::HTTP_SEE_OTHER);
        }

        return new Response(
            $this->twig->render('subscriptions/import/review.html.twig', [
                'review' => $review,
                'choices' => ImportChoice::cases(),
                'error' => $error,
            ]),
            null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
