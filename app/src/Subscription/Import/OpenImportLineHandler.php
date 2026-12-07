<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use App\Feed\Exception\NoFeedFound;
use App\Feed\FailureCause;
use App\Feed\FeedAddress;
use App\Feed\FeedFailure;
use App\Feed\FeedLocator;
use App\Feed\ReadingFailure;
use App\Feed\Refresh\Reading;
use App\Mercure\AccountHub;
use App\Repository\OpmlImportLineRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Opens a feed of an import as the form of "Subscriptions" would, and reads it at once with the document it received:
 * its articles exist before the feed enters the index of the account, so that they count as older than the
 * subscription. A feed that does not answer is kept with the address of the file, and marked as failing. Each line
 * sends the next one of its import, and the page of the import hears of it, and writes it in the account.
 */
#[AsMessageHandler]
final readonly class OpenImportLineHandler
{
    public function __construct(
        private OpmlImportLineRepository $lines,
        private FeedLocator $locator,
        private FirstReading $reading,
        private AccountHub $accounts,
        private ImportQueue $queue,
    ) {}

    public function __invoke(OpenImportLine $message): void
    {
        $line = $this->lines->findPending($message->line);
        $address = null === $line ? null : FeedAddress::tryFrom($line->address);
        if (null === $line || null === $address) {
            return;
        }

        try {
            $this->openAndRead($line, $address);
        } catch (\Throwable $exception) {
            // A line that the worker cannot open stays pending, goes again and fails again: the import would never end,
            // and the account would never import again. It is written as a feed that does not answer.
            $this->lines->markFailed($line->id, $address->recordKey(), FeedFailure::Unreadable);

            throw $exception;
        } finally {
            $this->queue->sendNext($message->account);
            $this->accounts->announce($message->account);
        }
    }

    private function openAndRead(PendingLine $line, FeedAddress $address): void
    {
        $opened = $this->open($address);
        $this->reading->apply($opened instanceof Reading ? $opened->document->kept : $address, $line->choice, $opened);
        if ($opened instanceof Reading && null !== $opened->feed) {
            $this->lines->markOpened($line->id, $opened->feed);
        }

        if ($opened instanceof ReadingFailure) {
            $this->lines->markFailed($line->id, $address->recordKey(), $opened->failure);
        }
    }

    private function open(FeedAddress $address): Reading|ReadingFailure
    {
        try {
            $located = $this->locator->locate($address->value);
        } catch (FeedUnreachable $exception) {
            return new ReadingFailure(FeedFailure::Unreachable, $exception->cause);
        } catch (FeedTooLarge) {
            return new ReadingFailure(FeedFailure::Unreadable, FailureCause::TooLarge);
        } catch (NoFeedFound) {
            return new ReadingFailure(FeedFailure::Unreadable, FailureCause::NotAFeed);
        }

        return null === $located->feed || null === $located->document
            ? new ReadingFailure(FeedFailure::Unreadable, FailureCause::NotAFeed)
            : new Reading($located->document, $located->feed);
    }
}
