<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AtProtoUser;
use App\Subscription\Import\Imports;
use App\Subscription\Import\ImportState;
use App\Subscription\RemovedFeed;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

/**
 * The page "Subscriptions", which the forms of SubscriptionsController, SubscribeController and ImportController
 * render again on a failure.
 */
final readonly class SubscriptionsPage
{
    public function __construct(
        private Environment $twig,
        private Security $security,
        private Imports $imports,
        private RequestStack $requests,
    ) {}

    /**
     * @param string               $typed       what the user typed, shown again as it was
     * @param ?TranslatableMessage $error       the message that says why nothing changed
     * @param bool                 $askApproval whether the page offers to approve RssBase again, as for an account
     *                                          without the write: the PDS refused a write, or the approval failed
     * @param bool                 $private     whether the form keeps "Private" checked
     */
    public function render(
        string $typed = '',
        ?TranslatableMessage $error = null,
        int $status = Response::HTTP_UNPROCESSABLE_ENTITY,
        bool $askApproval = false,
        bool $private = false,
    ): Response {
        return $this->page(
            ['address' => $typed, 'error' => $error, 'ask_approval' => $askApproval, 'private' => $private],
            null === $error ? Response::HTTP_OK : $status,
        );
    }

    /**
     * @param TranslatableMessage $error the message that says why the file is not imported
     */
    public function renderImportFailure(TranslatableMessage $error): Response
    {
        return $this->page(['import_error' => $error], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * The subscription that the screen "Edit" just deleted, which the list offers to put back.
     */
    private function removed(): ?RemovedFeed
    {
        $session = $this->requests->getSession();
        $flashes = $session instanceof FlashBagAwareSessionInterface
            ? $session->getFlashBag()->get(RemovedFeed::FLASH)
            : [];
        $removed = array_values(array_filter($flashes, static fn(mixed $flash): bool => $flash instanceof RemovedFeed));

        return $removed[0] ?? null;
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function page(array $variables, int $status): Response
    {
        $user = $this->security->getUser();

        return new Response($this->twig->render('subscriptions/index.html.twig', [
            'address' => '',
            'error' => null,
            'ask_approval' => false,
            'private' => false,
            'import_error' => null,
            'import_running' =>
                $user instanceof AtProtoUser && ImportState::Running === $this->imports->stateOf($user->did),
            'removed' => $this->removed(),
            ...$variables,
        ]), $status);
    }
}
