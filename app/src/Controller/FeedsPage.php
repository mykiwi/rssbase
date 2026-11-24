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
     * @param string               $typed       what the user typed, shown again as it was
     * @param ?TranslatableMessage $error       the message that says why nothing changed
     * @param bool                 $askApproval whether the page offers to approve RssBase again, as for an account
     *                                          without the write: the PDS refused a write, or the approval failed
     */
    public function render(
        string $typed = '',
        ?TranslatableMessage $error = null,
        int $status = Response::HTTP_UNPROCESSABLE_ENTITY,
        bool $askApproval = false,
    ): Response {
        return new Response(
            $this->twig->render('feeds/index.html.twig', [
                'address' => $typed,
                'error' => $error,
                'ask_approval' => $askApproval,
            ]),
            null === $error ? Response::HTTP_OK : $status,
        );
    }
}
