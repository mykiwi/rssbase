<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\AtProto\Identity\Did;
use App\Mercure\AccountListener;
use App\Mercure\Listening;
use App\Repository\OpmlImportSummaryRepository;
use App\Security\AtProtoUser;
use App\Subscription\Import\ImportQueue;
use App\Subscription\Import\ImportSummary;
use App\Subscription\Import\ImportWriter;
use App\Subscription\Import\WriteOutcome;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The page of the running import of the signed-in account, which leads to "Articles" once the import ends. The worker
 * opens the feeds without the tokens of the account, so this page writes them: when the worker announces a feed on the
 * Mercure hub, once enough wait, and every 30 seconds whatever waits. The lines whose message was lost go again at each
 * of these writings.
 */
#[AsLiveComponent]
final class ImportProgress
{
    use DefaultActionTrait;

    /**
     * The flash message that sums up the import on "Articles" (subscriptions/import/_done.html.twig).
     */
    public const string FLASH = 'import';

    /** Why the last writing failed: "unreachable" or "refused". */
    #[LiveProp]
    public ?string $error = null;

    public function __construct(
        private readonly ImportWriter $writer,
        private readonly OpmlImportSummaryRepository $summaries,
        private readonly ImportQueue $queue,
        private readonly Security $security,
        private readonly AccountListener $listener,
    ) {}

    #[LiveAction]
    public function write(Request $request, UrlGeneratorInterface $urls): ?RedirectResponse
    {
        $did = $this->did();
        $this->queue->sendAgain($did);

        return $this->keep($request, $urls, $this->writer->write($did));
    }

    #[LiveAction]
    public function writeEnough(Request $request, UrlGeneratorInterface $urls): ?RedirectResponse
    {
        return $this->keep($request, $urls, $this->writer->writeEnough($this->did()));
    }

    public function getSummary(): ?ImportSummary
    {
        return $this->summaries->summaryOf($this->did());
    }

    /**
     * A running import listens on the topic of the account, for as long as it runs.
     */
    public function getListening(): ?Listening
    {
        $this->listener->open();

        return $this->listener->current();
    }

    /**
     * Only the writing that ended the import sums it up: a page left open in another tab goes to "Articles" without it.
     */
    private function keep(Request $request, UrlGeneratorInterface $urls, WriteOutcome $outcome): ?RedirectResponse
    {
        $this->error = match ($outcome) {
            WriteOutcome::Written, WriteOutcome::Finished, WriteOutcome::Waiting => null,
            WriteOutcome::Unreachable => 'unreachable',
            WriteOutcome::Refused => 'refused',
        };

        $summary = $this->getSummary();
        if (null !== $summary && $summary->isRunning()) {
            return null;
        }

        $session = $request->getSession();
        if (
            WriteOutcome::Finished === $outcome
            && null !== $summary
            && $session instanceof FlashBagAwareSessionInterface
        ) {
            $session->getFlashBag()->add(self::FLASH, [
                'public' => $summary->counts->followedPublic,
                'private' => $summary->counts->followedPrivate,
                'kept' => $summary->counts->keptLocally,
                'already' => $summary->counts->alreadyFollowed,
                'failing' => \count($summary->failingKeys),
            ]);
        }

        return new RedirectResponse($urls->generate('feeds'));
    }

    private function did(): Did
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser
            ? $user->did
            : throw new \LogicException('The page of an import is for a signed-in account.');
    }
}
