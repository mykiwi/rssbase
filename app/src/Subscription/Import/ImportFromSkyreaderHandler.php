<?php

declare(strict_types=1);

namespace App\Subscription\Import;

use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Exception\WriteRefused;
use App\AtProto\Repo\RepoClient;
use App\AtProto\Repo\Write;
use App\Subscription\Subscription;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\Exception\RuntimeException as MercureUnreachable;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Copies the RSS and Atom subscriptions of Skyreader into the collection of RssBase, when the account has none there
 * yet. The import is complete or does not happen: the first batch that fails takes back the batches already written,
 * as a partial import would leave the account with subscriptions, and its next login would not import the rest. A
 * failure is silent: the next login tries again. Whatever happens, the page of the account hears that the import
 * ended.
 */
#[AsMessageHandler]
final readonly class ImportFromSkyreaderHandler
{
    public function __construct(
        private RepoClient $repo,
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
        $written = [];

        foreach (array_chunk($subscriptions, RepoClient::MAX_WRITES) as $batch) {
            try {
                $nonce = $this->repo->applyWrites($import->pds, $import->tokens, self::creations($batch), $nonce);
            } catch (ProviderUnreachable|WriteRefused $exception) {
                $this->takeBack($import, $written, $nonce);

                throw $exception;
            }

            $written[] = $batch;
        }
    }

    /**
     * @param list<non-empty-list<Subscription>> $written
     */
    private function takeBack(ImportFromSkyreader $import, array $written, ?string $nonce): void
    {
        foreach ($written as $batch) {
            try {
                $nonce = $this->repo->applyWrites(
                    $import->pds,
                    $import->tokens,
                    array_map(static fn(Subscription $subscription): Write => Write::delete(
                        Subscription::COLLECTION,
                        $subscription->key(),
                    ), $batch),
                    $nonce,
                );
            } catch (ProviderUnreachable|WriteRefused $exception) {
                $this->logger->error('An import of Skyreader stays partial: its next login will not import the rest.', [
                    'did' => $import->tokens->did->value,
                    'exception' => $exception,
                ]);

                return;
            }
        }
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
