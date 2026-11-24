<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

/**
 * The page "My feeds", which the forms of FeedsController and SubscribeController render again on a failure.
 */
final readonly class FeedsPage
{
    public function __construct(
        private Environment $twig,
    ) {}

    /**
     * @param string               $typed what the user typed, shown again as it was
     * @param ?TranslatableMessage $error the message that says why nothing changed
     */
    public function render(
        string $typed = '',
        ?TranslatableMessage $error = null,
        int $status = Response::HTTP_UNPROCESSABLE_ENTITY,
    ): Response {
        return new Response(
            $this->twig->render('feeds/index.html.twig', ['address' => $typed, 'error' => $error]),
            null === $error ? Response::HTTP_OK : $status,
        );
    }
}
