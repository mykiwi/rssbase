<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\JsonObject;
use App\Repository\AccountFeedRepository;
use App\Repository\AccountFeedSuggestions;
use App\Subscription\Place;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeHub;
use App\Tests\Fake\FakeLanguageModels;
use App\Tests\Fake\FakeSentryTransport;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The worker asks a language model for the categories of a feed, for a reader who follows it in private: what it sends,
 * what it keeps, and what it says when the model fails.
 */
final class SuggestCategoriesTest extends KernelTestCase
{
    use SearchesCategories;

    public function testTheModelGetsTheFeedAndThePublicCategoriesAndNothingOfTheReader(): void
    {
        $this->suggest(['existing' => ['Sport'], 'new' => []]);

        static::assertCount(1, FakeLanguageModels::requests());
        [$request] = FakeLanguageModels::requests();
        $titles = implode("\n", array_map(static fn(int $n): string => "- Post {$n}", range(start: 21, end: 2)));
        static::assertSame(<<<TEXT
            Feed: Letters
            Site: https://letters.fake.test/home
            Categories of the reader: "Mine", "Sport", "École"
            Already set on the feed: "Mine"

            Last articles:
            {$titles}
            TEXT, self::text($request->objects('contents')[0] ?? null));
        static::assertStringStartsWith(
            'You file an RSS feed in the categories of its reader.',
            (string) self::text($request->object('system_instruction')),
        );
        // Neither the account, nor the title that it gives the feed, nor a category of its other private subscriptions.
        $sent = (string) json_encode($request->all(), \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        foreach ([$this->alice->value, FakeAtProtoNetwork::ALICE, 'my ex', 'Illness', 'SPORT', 'Therapy'] as $private) {
            static::assertStringNotContainsString($private, $sent);
        }
        static::assertSame(
            ['existing', 'new'],
            $request->object('generationConfig')?->object('responseJsonSchema')?->strings('required'),
        );
    }

    public function testTheAnswerIsKeptForTheReaderAndAnnouncedToItsPages(): void
    {
        $askedAt = $this->clock->now();
        $this->clock->sleep(4);

        $this->suggest(['existing' => ['sport'], 'new' => ['Correspondence']], $askedAt);

        static::assertSame(['sport', 'Correspondence'], $this->kept());
        static::assertCount(1, FakeHub::updates());
        static::assertTrue(FakeHub::updates()[0]->isPrivate());
        static::assertSame(['urn:rssbase:account:' . $this->alice->value], FakeHub::updates()[0]->getTopics());
        // The journal of the administrators would name the categories of the reader.
        static::assertSame(0, self::service(Connection::class)->fetchOne('SELECT COUNT(*) FROM language_model_call'));
        \Sentry\traceMetrics()->flush();
        static::assertSame(1, FakeSentryTransport::counter('category.suggestion', ['result' => 'suggested']));
        static::assertSame(960, FakeSentryTransport::counter('category.suggestion.tokens'));
        static::assertSame([4], FakeSentryTransport::distribution('category.suggestion.delay'));

        // A second search, asked for again after the delay of the first one, has its answer already.
        $this->suggest(['existing' => [], 'new' => []]);
        static::assertCount(1, FakeLanguageModels::requests());
        static::assertSame(['sport', 'Correspondence'], $this->kept());
    }

    public function testNoSuitableCategoryIsAResultToo(): void
    {
        $this->suggest(['existing' => [], 'new' => []]);

        static::assertSame([], $this->kept());
        \Sentry\traceMetrics()->flush();
        static::assertSame(1, FakeSentryTransport::counter('category.suggestion', ['result' => 'none']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>|string, ?int}>
     */
    public static function failures(): iterable
    {
        yield 'the API refuses' => ['', 503];
        yield 'an answer out of the form' => [['existing' => 'Sport'], null];
        yield 'an answer that is no JSON' => ['Sport suits this feed.', null];
    }

    /**
     * @param array<string, mixed>|string $answer
     */
    #[DataProvider('failures')]
    public function testAFailureEndsTheSearchAndIsAnnounced(array|string $answer, ?int $status): void
    {
        if (null !== $status) {
            FakeAtProtoNetwork::refuseRequestsTo('generativelanguage.googleapis.com', $status, 'UNAVAILABLE');
        }
        $suggestions = self::service(AccountFeedSuggestions::class);
        $suggestions->takeSearch($this->alice, self::key(), $this->clock->now());

        $this->suggest($answer);

        static::assertNull($this->kept());
        static::assertSame(0, $suggestions->state($this->alice, self::key())?->secondsLeft($this->clock->now()));
        static::assertCount(1, FakeHub::updates());
        \Sentry\traceMetrics()->flush();
        static::assertSame(1, FakeSentryTransport::counter('category.suggestion', ['result' => 'failed']));
        \Sentry\logger()->flush();
        static::assertContains(
            'A language model gave no answer in the form asked for.',
            FakeSentryTransport::logMessages(),
        );
        static::assertSame([], FakeSentryTransport::events());
    }

    public function testALateFailureLeavesTheSearchTakenSince(): void
    {
        $suggestions = self::service(AccountFeedSuggestions::class);
        $askedAt = $this->clock->now();
        $suggestions->takeSearch($this->alice, self::key(), $askedAt);
        $this->clock->sleep(29);
        static::assertTrue($suggestions->takeSearch($this->alice, self::key(), $this->clock->now()));
        FakeAtProtoNetwork::refuseRequestsTo('generativelanguage.googleapis.com', 503, 'UNAVAILABLE');

        $this->suggest('', $askedAt);

        static::assertSame(28, $suggestions->state($this->alice, self::key())?->secondsLeft($this->clock->now()));
    }

    public function testAReaderWhoLeftTheFeedAsksNothing(): void
    {
        self::service(AccountFeedRepository::class)->follow($this->alice, [], Place::cases(), $this->clock->now());

        $this->suggest(['existing' => ['Sport'], 'new' => []]);

        static::assertSame([], FakeLanguageModels::requests());
        static::assertSame([], FakeHub::updates());
    }

    private static function text(?JsonObject $content): ?string
    {
        return ($content?->objects('parts')[0] ?? null)?->string('text');
    }
}
