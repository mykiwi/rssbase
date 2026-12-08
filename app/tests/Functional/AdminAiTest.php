<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Article\Analysis\AnalysisAnswer;
use App\Article\Analysis\AnalysisPrompt;
use App\Article\Analysis\AnalyzeArticle;
use App\Article\Analysis\ArticleKind;
use App\Article\Analysis\LanguageModels;
use App\Article\Analysis\ModelCall;
use App\Repository\ArticleAnalysisRepository;
use App\Repository\LanguageModelCallRepository;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\GetsServices;
use App\Tests\Integration\AddsArticles;
use App\Tests\Integration\ResetsTheReading;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The page "AI data" of the administration frames the pages of EasyAdmin (App\Controller\Admin\): the calls to the
 * language model and the analyses of the articles, to browse and search, and to read only.
 */
final class AdminAiTest extends WebTestCase
{
    use AddsArticles;
    use GetsServices;
    use ResetsTheReading;
    use SignsInThroughTheFakeProvider;

    private const string FEED = 'https://deals.fake.test/feed.xml';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
        self::resetTheReading();
    }

    public function testAnAdministratorReadsAndSearchesTheCallsToTheModel(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        [$answered, $refused] = self::addArticles(self::FEED, count: 2, from: '2026-12-01 10:00', prefix: 'Deal');
        self::record($answered, 200, '{"choices":[{"message":{"content":"{\"kind\":\"promotion\"}"}}]}', null);
        self::record(
            $refused,
            429,
            '{"error":"RateLimitExceeded"}',
            'RateLimitExceededException: Rate limit exceeded.',
        );

        $this->client->request('GET', uri: '/admin/ai');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="admin-ai"][aria-current="page"]');
        self::assertSelectorExists('iframe[data-test="ai-frame"][src="/admin/ai/data/language-model-call"]');

        $this->client->request('GET', uri: '/admin/ai/data');

        self::assertResponseRedirects('/admin/ai/data/language-model-call');
        $list = $this->client->followRedirect()->filter('table')->text();
        static::assertStringContainsString('Deal 0', $list);
        static::assertStringContainsString('Deal 1', $list);

        // The search reads the answer of the API, the refusal too.
        $found = $this->client->request('GET', uri: '/admin/ai/data/language-model-call?query=RateLimitExceeded');

        self::assertResponseIsSuccessful();
        static::assertStringContainsString('Deal 1', $found->filter('table')->text());
        static::assertStringNotContainsString('Deal 0', $found->filter('table')->text());

        // The page of a call shows its request and its answer in full, indented.
        $call = self::connection()
            ->fetchOne('SELECT language_model_call_id FROM language_model_call WHERE status = 200');
        $page = $this->client->request('GET', uri: "/admin/ai/data/language-model-call/{$call}");

        self::assertResponseIsSuccessful();
        $code = $page->filter('textarea[data-ea-code-editor-field]')->each(static fn($field): string => $field->text());
        static::assertCount(2, $code);
        static::assertStringContainsString('"content": "Title: Deal 0', $code[0]);
        static::assertStringContainsString('"choices": [', $code[1]);

        // Nothing writes: EasyAdmin refuses the actions that the pages leave out.
        $this->client->request('GET', uri: "/admin/ai/data/language-model-call/{$call}/edit");

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnAdministratorReadsTheAnalyses(): void
    {
        $this->signIn(FakeAtProtoNetwork::BOB, FakeAtProtoNetwork::BOB_DID);
        [$article] = self::addArticles(self::FEED, count: 1, from: '2026-12-01 10:00', prefix: 'Deal');
        self::service(ArticleAnalysisRepository::class)
            ->save(
                $article,
                self::feedId(),
                new AnalysisAnswer(ArticleKind::Promotion, true, 'A robot vacuum at 199 euros', false, null),
                LanguageModels::OPENROUTER_MODEL,
                AnalysisPrompt::VERSION,
                new \DateTimeImmutable('2026-12-01 10:05'),
            );

        $list = $this->client->request('GET', uri: '/admin/ai/data/article-analysis');

        self::assertResponseIsSuccessful();
        static::assertStringContainsString('A robot vacuum at 199 euros', $list->filter('table')->text());
    }

    #[DataProvider('pages')]
    public function testAnAccountThatIsNotListedCannotSeeThem(string $page): void
    {
        $this->signIn(FakeAtProtoNetwork::ALICE, FakeAtProtoNetwork::ALICE_DID);

        $this->client->request('GET', uri: $page);

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('pages')]
    public function testAVisitorIsSentToTheLogin(string $page): void
    {
        $this->client->request('GET', uri: $page);

        self::assertResponseRedirects('/login');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'the frame' => ['/admin/ai'];
        yield 'the dashboard' => ['/admin/ai/data'];
        yield 'the calls' => ['/admin/ai/data/language-model-call'];
        yield 'the analyses' => ['/admin/ai/data/article-analysis'];
    }

    private function signIn(string $handle, string $did): void
    {
        self::answer($this->client, self::submitHandle($this->client, $handle), $did);
    }

    private static function record(Uuid $article, int $status, string $response, ?string $error): void
    {
        $request = [
            'model' => LanguageModels::OPENROUTER_MODEL,
            'messages' => [['role' => 'user', 'content' => "Title: Deal 0\n"]],
        ];
        self::service(LanguageModelCallRepository::class)
            ->record(
                $article,
                self::feedId(),
                new AnalyzeArticle($article->toRfc4122()),
                new ModelCall(
                    'openrouter',
                    LanguageModels::OPENROUTER_MODEL,
                    $request,
                    $status,
                    $response,
                    null,
                    $error,
                    null,
                    1200,
                ),
                AnalysisPrompt::VERSION,
                new \DateTimeImmutable('2026-12-01 10:05'),
            );
    }

    private static function feedId(): int
    {
        return (int) self::connection()->fetchOne('SELECT feed_id FROM feed WHERE url = ?', [self::FEED]);
    }

    private static function connection(): Connection
    {
        return self::service(Connection::class);
    }
}
