<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\AtProto\Identity\Did;
use App\Feed\FeedFailure;
use App\Mercure\AccountListener;
use App\Mercure\Listening;
use App\Repository\OpmlImportSummaryRepository;
use App\Security\AtProtoUser;
use App\Subscription\Import\ImportQueue;
use App\Subscription\Import\ImportSummary;
use App\Subscription\Import\ImportWriter;
use App\Subscription\Import\WriteOutcome;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The page of the import of the signed-in account: its progress while it runs, then its summary. The worker opens the
 * feeds without the tokens of the account, so this page writes them: when the worker announces a feed on the Mercure
 * hub, once enough wait, and every 30 seconds whatever waits. The lines whose message was lost go again at each of
 * these writings.
 */
#[AsLiveComponent]
final class ImportProgress
{
    use DefaultActionTrait;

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
    public function write(): void
    {
        $did = $this->did();
        $this->queue->sendAgain($did);
        $this->keep($this->writer->write($did));
    }

    #[LiveAction]
    public function writeEnough(): void
    {
        $this->keep($this->writer->writeEnough($this->did()));
    }

    public function getSummary(): ?ImportSummary
    {
        return $this->summaries->summaryOf($this->did());
    }

    /**
     * @return list<array{title: string, failure: FeedFailure}>
     */
    public function getFailing(ImportSummary $summary): array
    {
        return $this->summaries->findFailingAmong($this->did(), $summary->failingKeys);
    }

    /**
     * A running import listens on the topic of the account, for as long as it runs.
     */
    public function getListening(): ?Listening
    {
        $this->listener->open();

        return $this->listener->current();
    }

    private function keep(WriteOutcome $outcome): void
    {
        $this->error = match ($outcome) {
            WriteOutcome::Written, WriteOutcome::Waiting => null,
            WriteOutcome::Unreachable => 'unreachable',
            WriteOutcome::Refused => 'refused',
        };
    }

    private function did(): Did
    {
        $user = $this->security->getUser();

        return $user instanceof AtProtoUser
            ? $user->did
            : throw new \LogicException('The page of an import is for a signed-in account.');
    }
}
