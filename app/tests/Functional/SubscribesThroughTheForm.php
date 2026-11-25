<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Subscription\Subscription;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Alice signs in, then types an address in the form of "Subscriptions", as a browser without JavaScript does.
 */
trait SubscribesThroughTheForm
{
    use SignsInThroughTheFakeProvider;

    private KernelBrowser $client;

    private function signIn(): void
    {
        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::ALICE),
            FakeAtProtoNetwork::ALICE_DID,
        );
    }

    private function subscribe(string $address): Crawler
    {
        $this->client->request('GET', uri: '/subscriptions');
        $this->client->submitForm('Subscribe', ['address' => $address]);

        return $this->client->getCrawler();
    }

    /**
     * @return list<string> the addresses of the feeds that the repository of Alice holds
     */
    private static function followedFeeds(): array
    {
        return array_values(array_map(
            static fn(array $value): string => \is_string($value['feedUrl'] ?? null) ? $value['feedUrl'] : '',
            FakeRepository::records(FakeAtProtoNetwork::ALICE_DID, Subscription::COLLECTION),
        ));
    }
}
