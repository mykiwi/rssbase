<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\Directory;

use App\AtProto\BoundedHttpClient;
use App\AtProto\Directory\AccountDirectory;
use App\AtProto\Directory\Suggestion;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeDirectory;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class AccountDirectoryTest extends TestCase
{
    private AccountDirectory $directory;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->directory = new AccountDirectory(
            new BoundedHttpClient(new MockHttpClient(new FakeAtProtoNetwork())),
            FakeDirectory::URL,
        );
    }

    #[TestWith(['ali'])]
    #[TestWith(['  @ALI '])]
    public function testAnAccountIsFoundByTheStartOfItsHandleWithItsNameAndAvatar(string $input): void
    {
        $suggestions = $this->directory->search($input) ?? [];

        static::assertCount(1, $suggestions);
        static::assertSame(FakeAtProtoNetwork::ALICE, $suggestions[0]->handle->value);
        static::assertSame(FakeAtProtoNetwork::ALICE_DID, $suggestions[0]->did->value);
        static::assertSame('Alice', $suggestions[0]->displayName);
        static::assertSame(FakeAtProtoNetwork::ALICE_AVATAR_CID, $suggestions[0]->avatar?->value);
    }

    public function testAnAccountWithoutNameOrAvatarIsSuggestedWithItsHandleAlone(): void
    {
        $suggestions = $this->directory->search('bob') ?? [];

        static::assertSame([FakeAtProtoNetwork::BOB], self::handles($suggestions));
        static::assertNull($suggestions[0]->displayName);
        static::assertNull($suggestions[0]->avatar);
    }

    public function testAnAccountHiddenFromVisitorsIsNeverSuggested(): void
    {
        static::assertSame([FakeAtProtoNetwork::ALICE], self::handles($this->directory->search('al')));
    }

    public function testAtMostFiveAccountsAreSuggestedInTheOrderOfTheDirectory(): void
    {
        foreach (range(start: 1, end: 7) as $number) {
            FakeDirectory::add("many{$number}.fake.test", "did:plc:many{$number}34567abcdefghijklm");
        }

        static::assertSame(
            ['many1.fake.test', 'many2.fake.test', 'many3.fake.test', 'many4.fake.test', 'many5.fake.test'],
            self::handles($this->directory->search('many')),
        );
    }

    public function testAnAccountThatTheDirectoryCannotDescribeIsLeftOut(): void
    {
        FakeDirectory::add('handle.invalid', did: 'did:plc:invalid4567abcdefghijklm');
        FakeDirectory::add('nodid.fake.test', did: 'not a did');
        FakeDirectory::add('../evil', did: 'did:plc:evil234567abcdefghijklmn');

        static::assertSame([], $this->directory->search('handle'));
        static::assertSame([], $this->directory->search('nodid'));
        static::assertSame([], $this->directory->search('..'));
    }

    public function testAnAvatarOutsideTheCdnPathOfTheAccountIsLeftOut(): void
    {
        FakeDirectory::add(
            'dave.fake.test',
            did: 'did:plc:dave234567abcdefghijklmn',
            avatar: '../../did:plc:other/bafkreiother',
        );

        $suggestions = $this->directory->search('dave') ?? [];

        static::assertCount(1, $suggestions);
        static::assertNull($suggestions[0]->avatar);
    }

    public function testASingleCharacterAsksNothingOfTheDirectory(): void
    {
        static::assertSame([], $this->directory->search('@a'));
        static::assertSame([], FakeAtProtoNetwork::requests());
    }

    #[TestWith(['slow'])]
    #[TestWith(['unreachable'])]
    #[TestWith(['refusing'])]
    public function testAFailingDirectoryGivesNoSuggestionWithinTheTimeLimit(string $failure): void
    {
        match ($failure) {
            'slow' => FakeDirectory::makeSlow(),
            'unreachable' => FakeAtProtoNetwork::makeUnreachable('public.api.bsky.app'),
            default => FakeAtProtoNetwork::refuseRequestsTo(
                'public.api.bsky.app',
                status: 429,
                error: 'RateLimitExceeded',
            ),
        };

        $start = microtime(true);
        static::assertNull($this->directory->search('ali'));
        static::assertLessThan(3.0, microtime(true) - $start);
    }

    /**
     * @param ?list<Suggestion> $suggestions
     *
     * @return list<string>
     */
    private static function handles(?array $suggestions): array
    {
        static::assertNotNull($suggestions);

        return array_map(static fn(Suggestion $suggestion): string => $suggestion->handle->value, $suggestions);
    }
}
