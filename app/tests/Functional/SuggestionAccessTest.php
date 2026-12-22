<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeWeb;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Who sees "AI suggestions" on the screen "Edit", and for which feeds.
 */
final class SuggestionAccessTest extends WebTestCase
{
    use FilesAFeedAsBob;

    public function testAReaderWhoIsNoAdministratorNeitherSeesNorReachesThem(): void
    {
        self::follow(self::FEED, ['Sport'], FakeAtProtoNetwork::ALICE_DID);
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        $this->assertNoSuggestions();
        self::assertSelectorTextContains('[data-test="category-list"]', 'Sport');

        // The component does not catch the exceptions of the kernel, which answers 403 in production.
        $this->expectException(AccessDeniedException::class);
        $this->component()->call('search');
    }

    /**
     * @return iterable<string, array{list<string>, list<array<string, string>>, array<string, string>}>
     */
    public static function feedsWithoutSuggestions(): iterable
    {
        $full = array_map(static fn(int $n): string => "C{$n}", range(start: 1, end: 10));

        $articles = [['guid' => '1', 'title' => 'A post']];

        yield '10 categories already' => [$full, $articles, []];
        yield 'no article' => [[], [], []];
        yield 'the switch of the model at 0' => [[], $articles, ['ARTICLE_ANALYSIS' => '0']];
        yield 'no key' => [[], $articles, ['GEMINI_API_KEY' => '']];
    }

    /**
     * @param list<string>                $categories
     * @param list<array<string, string>> $articles
     * @param array<string, string>       $environment
     */
    #[DataProvider('feedsWithoutSuggestions')]
    public function testNothingIsSuggestedFor(array $categories, array $articles, array $environment): void
    {
        FakeWeb::feed(self::FEED, title: 'Letters', items: $articles);
        self::follow(self::FEED, $categories);
        $kept = [];
        foreach ($environment as $name => $value) {
            $kept[$name] = $_ENV[$name] ?? null;
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        try {
            $this->signIn();
            $this->assertNoSuggestions();
            $this->component()->call('search');
            static::assertSame([], FakeLanguageModels::requests());
        } finally {
            foreach ($kept as $name => $value) {
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }

            self::ensureKernelShutdown();
        }
    }

    public function testTheProposalOfAMergeSuggestsForTheSubscriptionThatRemains(): void
    {
        $remaining = 'https://remaining.fake.test/feed.xml';
        FakeWeb::feed($remaining, title: 'Remaining', items: [['guid' => '1', 'title' => 'A post']]);
        self::follow(self::FEED, ['Sport']);
        self::follow($remaining, ['News']);
        $this->signIn();

        $edit = $this->client->request('GET', '/feeds/' . self::key(self::FEED) . '/edit');
        $proposal = $this->client->submit($edit->filter('[data-test="edit"]')->form(['address' => $remaining]));

        self::assertSelectorExists('[data-test="edit-merge"]');
        static::assertStringContainsString(
            self::key($remaining),
            (string) $proposal->filter('[data-test="category-suggestions"]')->attr('data-live-props-value'),
        );
    }

    private function assertNoSuggestions(): void
    {
        $this->client->request('GET', '/feeds/' . self::key(self::FEED) . '/edit');
        static::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="category-list"]');
        self::assertSelectorNotExists('[data-test="category-suggestions"]');
        self::assertSelectorNotExists('[data-test="categories-suggestions"]');
    }
}
