<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeDirectory;
use App\Tests\ResetsRateLimiters;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

final class LoginSuggestionsComponentTest extends WebTestCase
{
    use InteractsWithLiveComponents;
    use ResetsRateLimiters;

    private const string ALICE_AVATAR =
        '/avatars/' . FakeAtProtoNetwork::ALICE_DID . '/' . FakeAtProtoNetwork::ALICE_AVATAR_CID;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
    }

    #[TestWith([''])]
    #[TestWith(['@a'])]
    public function testUnderTwoCharactersTheFieldHasNoListAndAsksNothing(string $query): void
    {
        $page = $this->createLiveComponent('LoginForm', ['query' => $query])->render()->crawler();

        static::assertCount(0, $page->filter('[role="option"]'));
        static::assertSame('', trim($page->filter('[data-test="suggestions-count"]')->text()));
        static::assertSame([], self::directoryRequests());
    }

    public function testTheAccountsOfTheDirectoryComeWithTheTypedHandleLast(): void
    {
        $page = $this->createLiveComponent('LoginForm', ['query' => '@Ali'])->render()->crawler();

        $suggestion = $page->filter('[data-test="suggestion"]');
        static::assertCount(1, $suggestion);
        static::assertSame('Alice', $suggestion->filter('[data-test="suggestion-name"]')->text());
        static::assertSame(FakeAtProtoNetwork::ALICE, $suggestion->filter('[data-test="suggestion-handle"]')->text());
        static::assertSame('ali', $suggestion->filter('strong')->text());
        static::assertSame(self::ALICE_AVATAR, $suggestion->filter('img')->attr('src'));
        static::assertSame(
            ['handle-option-1', 'handle-option-typed'],
            $page->filter('[role="option"]')->each(static fn(Crawler $option): string => (string) $option->attr('id')),
        );
        static::assertSame(
            'Continue with “ali.bsky.social”',
            trim($page->filter('[data-test="suggestion-typed"]')->text()),
        );
        static::assertSame('1 suggestion', trim($page->filter('[data-test="suggestions-count"]')->text()));
    }

    public function testAnAccountWithoutNameOrAvatarIsListedByItsHandleWithTheNeutralImage(): void
    {
        $suggestion = $this
            ->createLiveComponent('LoginForm', ['query' => 'bob'])
            ->render()
            ->crawler()
            ->filter('[data-test="suggestion"]');

        static::assertSame(FakeAtProtoNetwork::BOB, $suggestion->filter('[data-test="suggestion-handle"]')->text());
        static::assertCount(0, $suggestion->filter('[data-test="suggestion-name"]'));
        static::assertCount(1, $suggestion->filter('[data-test="suggestion-avatar-neutral"]'));
    }

    public function testATermThatFindsNoAccountSaysSoAndKeepsTheTypedHandle(): void
    {
        $page = $this->createLiveComponent('LoginForm', ['query' => 'zzq'])->render()->crawler();

        static::assertSame('No account found for “zzq”', $page->filter('[data-test="suggestions-none"]')->text());
        static::assertSame(
            'Continue with “zzq.bsky.social”',
            trim($page->filter('[data-test="suggestion-typed"]')->text()),
        );
    }

    public function testWithoutTheDirectoryTheFieldHasNoListAndNoMessage(): void
    {
        FakeAtProtoNetwork::makeUnreachable('public.api.bsky.app');

        self::assertFieldWithoutList($this->createLiveComponent('LoginForm', ['query' => 'ali'])->render()->crawler());
    }

    public function testPastTheLimitOfAnAddressTheFieldHasNoListAndAsksNothing(): void
    {
        $component = $this->createLiveComponent('LoginForm', ['query' => 'a']);
        $component->render();
        $limiter = static::getContainer()->get('limiter.login_suggestions');
        static::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);
        $limiter->create('127.0.0.1')->consume(60);

        self::assertFieldWithoutList($component->set('query', value: 'ali')->render()->crawler());
        static::assertSame([], self::directoryRequests());
    }

    /**
     * The component answers on /_components: its renders must keep the language of the site they come from.
     */
    public function testOnTheFrenchSiteTheRendersStayInFrench(): void
    {
        $page = $this
            ->createLiveComponent('LoginForm', ['query' => 'a'])
            ->setRouteLocale('fr')
            ->set('query', value: 'zzq')
            ->render()
            ->crawler();

        static::assertSame('Se connecter', $page->filter('h1')->text());
        static::assertSame(
            "Aucun compte trouvé pour «\u{202F}zzq\u{202F}»",
            $page->filter('[data-test="suggestions-none"]')->text(),
        );
    }

    private static function assertFieldWithoutList(Crawler $page): void
    {
        static::assertCount(0, $page->filter('[role="option"]'));
        static::assertCount(0, $page->filter('[data-test="suggestions-none"]'));
        static::assertSame('', trim($page->filter('[data-test="suggestions-count"]')->text()));
    }

    /**
     * @return list<string>
     */
    private static function directoryRequests(): array
    {
        return array_values(array_filter(FakeAtProtoNetwork::requests(), static fn(
            string $request,
        ): bool => str_contains($request, FakeDirectory::URL)));
    }
}
