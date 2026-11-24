<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Repo\Record;
use App\AtProto\Repo\RecordDatetime;
use App\AtProto\Repo\RepoClient;
use App\AtProto\Repo\Write;
use App\Subscription\FollowedFeeds;
use App\Subscription\Subscription;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\Exception\RuntimeException as MercureUnreachable;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Copies the RSS and Atom subscriptions of Skyreader into the collection of RssBase, when the account has none there
 * yet. The import is complete or does not happen: a partial import would leave the account with subscriptions, and
 * its next login would not import the rest. A failure is silent: the next login tries again. Whatever happens, the
 * feeds of the account are read, and the page of the account hears that the import ended.
 *
 * The import cannot stop a worker that is killed between two batches: those already written stay, and the account
 * keeps a partial import. Two imports of one account never run at the same time, as one worker consumes the queue in
 * order: the second one finds the subscriptions of the first. Two workers would let one take back what the other is
 * writing.
 */
#[AsMessageHandler]
final readonly class ImportFromSkyreaderHandler
{
    public function __construct(
        private RepoClient $repo,
        private FollowedFeeds $followedFeeds,
        private HubInterface $hub,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(ImportFromSkyreader $import): void
    {
        try {
            $this->import($import);
        } catch (ProviderUnreachable|WriteRefused $exception) {
            $this->logger->warning('The subscriptions of Skyreader were not imported.', [
                'did' => $import->tokens->did->value,
                'exception' => $exception,
            ]);
        }

        // The imported feeds are read at once, and their articles reach the page of the account as each reading ends.
        $this->followedFeeds->of($import->tokens->did);

        try {
            $this->hub->publish(new Update(PendingImport::topicOf($import->tokens->did), data: '{}', private: true));
        } catch (MercureUnreachable $exception) {
            $this->logger->warning('The end of an import was not published.', ['exception' => $exception]);
        }
    }

    /**
     * @throws ProviderUnreachable
     * @throws WriteRefused
     */
    private function import(ImportFromSkyreader $import): void
    {
        $did = $import->tokens->did;

        if ($this->repo->hasRecords($import->pds, $did, Subscription::COLLECTION)) {
            return;
        }

        $subscriptions = SkyreaderSelection::subscriptionsOf(
            $this->repo->listRecords($import->pds, $did, SkyreaderSelection::COLLECTION),
            new \DateTimeImmutable(),
        );
        $nonce = null;

        foreach (array_chunk($subscriptions, RepoClient::MAX_WRITES) as $batch) {
            try {
                $nonce = $this->repo->applyWrites($import->pds, $import->tokens, self::creations($batch), $nonce);
            } catch (ProviderUnreachable|WriteRefused $exception) {
                if (!$this->isComplete($import, $subscriptions, $nonce)) {
                    throw $exception;
                }

                return;
            }
        }
    }

    /**
     * After a failed batch, what the import wrote is read again: a batch may be written although its answer was lost.
     * A complete import stays, a partial one is taken back. A record of the import has its key and its date: a
     * subscription made by hand in the meantime is not taken back.
     *
     * @param list<Subscription> $subscriptions
     */
    private function isComplete(ImportFromSkyreader $import, array $subscriptions, ?string $nonce): bool
    {
        $dates = [];
        foreach ($subscriptions as $subscription) {
            $dates[$subscription->key()] = RecordDatetime::write($subscription->createdAt);
        }

        try {
            $written = array_values(array_filter(
                $this->repo->listRecords($import->pds, $import->tokens->did, Subscription::COLLECTION),
                static fn(Record $record): bool => (
                    \array_key_exists($record->key, $dates)
                    && $dates[$record->key] === $record->value->string('createdAt')
                ),
            ));

            if (\count($written) === \count($subscriptions)) {
                return true;
            }

            foreach (array_chunk($written, RepoClient::MAX_WRITES) as $batch) {
                $nonce = $this->repo->applyWrites($import->pds, $import->tokens, self::deletions($batch), $nonce);
            }
        } catch (ProviderUnreachable|WriteRefused $exception) {
            $this->logger->error('An import of Skyreader stays partial: its next login will not import the rest.', [
                'did' => $import->tokens->did->value,
                'exception' => $exception,
            ]);
        }

        return false;
    }

    /**
     * @param non-empty-list<Record> $batch
     *
     * @return non-empty-list<Write>
     */
    private static function deletions(array $batch): array
    {
        return array_map(static fn(Record $record): Write => Write::delete(
            Subscription::COLLECTION,
            $record->key,
        ), $batch);
    }

    /**
     * @param non-empty-list<Subscription> $batch
     *
     * @return non-empty-list<Write>
     */
    private static function creations(array $batch): array
    {
        return array_map(static fn(Subscription $subscription): Write => Write::create(
            Subscription::COLLECTION,
            $subscription->key(),
            $subscription->record(),
        ), $batch);
    }
}
