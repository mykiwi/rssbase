<?php

declare(strict_types=1);

namespace App\Tests\Integration\Feed;

use App\Feed\NewAddress\AddressSearch;
use App\Repository\FeedRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A feed read once, whose address then answers 404, and the search of its site for its new address.
 *
 * @require-extends KernelTestCase
 */
trait SearchesTheSite
{
    use RefreshesTheFeed;

    private const string SITE = 'https://blog.fake.test/';

    /**
     * Reads the feed once, with an entry for each link, then the feed answers 404.
     *
     * @param list<string> $links
     */
    private function readThenLose(array $links, string $site = self::SITE): void
    {
        FakeWeb::feed(self::FEED, title: 'My Blog', items: array_map(self::item(...), $links), site: $site);
        $this->refresh();
        FakeAtProtoNetwork::publish(self::FEED, body: '', status: 404, contentType: 'text/html');
    }

    private function search(?AddressSearch $search = null): ?string
    {
        $feed = self::service(FeedRepository::class)->findOneByKey(self::address()->recordKey());

        return ($search ?? self::service(AddressSearch::class))->search(
            $feed ?? throw new \LogicException('No feed.'),
        )?->value;
    }

    /**
     * @return array<string, string>
     */
    private static function item(string $link): array
    {
        return ['guid' => $link, 'link' => $link, 'title' => $link];
    }
}
