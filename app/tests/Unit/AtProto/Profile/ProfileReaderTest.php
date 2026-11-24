<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\Profile;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\AtProto\Identity\Identity;
use App\AtProto\Profile\Post;
use App\AtProto\Profile\ProfileReader;
use App\Tests\Fake\FakeAtProtoNetwork;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class ProfileReaderTest extends TestCase
{
    private const string PDS = 'https://pds.fake.test';
    private const string RECORD =
        self::PDS
            . '/xrpc/com.atproto.repo.getRecord?repo=did:plc:carol234567abcdefghijklm&collection=app.bsky.actor.profile&rkey=self';
    private const string POSTS = 'at://did:plc:carol234567abcdefghijklm/app.bsky.feed.post/';
    private const string CID = 'bafkreicarolavatar234567abcdefghijklmnopqrstuvwxyz2345';

    private ProfileReader $reader;
    private Identity $carol;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->reader = new ProfileReader(new MockHttpClient(new FakeAtProtoNetwork()));
        $this->carol = new Identity(
            Did::fromString('did:plc:carol234567abcdefghijklm'),
            Handle::fromString('carol.fake.test'),
            FakeAtProtoNetwork::pds(),
        );
    }

    public function testTheNameAndTheAvatarComeFromTheProfileRecordOnThePds(): void
    {
        FakeAtProtoNetwork::publish(self::RECORD, [
            'value' => [
                '$type' => 'app.bsky.actor.profile',
                'displayName' => ' Carol ',
                'avatar' => ['$type' => 'blob', 'ref' => ['$link' => self::CID], 'mimeType' => 'image/png'],
            ],
        ]);

        $profile = $this->reader->read($this->carol);

        static::assertSame('Carol', $profile->displayName);
        static::assertSame(self::CID, $profile->avatar?->value);
    }

    public function testAProfileWithoutAvatarHasNoImage(): void
    {
        FakeAtProtoNetwork::publish(self::RECORD, ['value' => [
            '$type' => 'app.bsky.actor.profile',
            'displayName' => 'Carol',
        ]]);

        $profile = $this->reader->read($this->carol);

        static::assertSame('Carol', $profile->displayName);
        static::assertNull($profile->avatar);
    }

    public function testAnAvatarReferenceThatIsNotACidHasNoImage(): void
    {
        FakeAtProtoNetwork::publish(self::RECORD, ['value' => ['avatar' => ['ref' => ['$link' => '../../evil?x=']]]]);

        static::assertNull($this->reader->read($this->carol)->avatar);
    }

    public function testAProfileHiddenFromVisitorsSaysSo(): void
    {
        FakeAtProtoNetwork::publish(self::RECORD, [
            'value' => [
                '$type' => 'app.bsky.actor.profile',
                'labels' => [
                    '$type' => 'com.atproto.label.defs#selfLabels',
                    'values' => [['val' => '!no-unauthenticated']],
                ],
            ],
        ]);

        static::assertTrue($this->reader->read($this->carol)->hiddenFromVisitors);
    }

    public function testTheLatestPostsComeNewestFirstWithoutRepliesNorPostsWithoutText(): void
    {
        $posts = $this->reader->latestPosts(
            new Identity(
                Did::fromString(FakeAtProtoNetwork::ALICE_DID),
                Handle::fromString(FakeAtProtoNetwork::ALICE),
                FakeAtProtoNetwork::pds(),
            ),
            count: 3,
        );

        static::assertSame(
            ['Reading my feeds on RssBase.', 'Second post.', 'First post.'],
            array_map(static fn(Post $post): string => $post->text, $posts),
        );
        static::assertSame('2026-11-23T09:00:00+00:00', $posts[0]->createdAt->format(\DATE_ATOM));
        static::assertSame('3m6reading222', $posts[0]->rkey);
    }

    public function testAPostWithoutADateOfAtProtocolOrOfAnotherAccountIsLeftOut(): void
    {
        FakeAtProtoNetwork::publish(self::PDS
        . '/xrpc/com.atproto.repo.listRecords?repo=did:plc:carol234567abcdefghijklm&collection=app.bsky.feed.post&limit=10', [
            'records' => [
                ['uri' => self::POSTS . '3m6tomorrow22', 'value' => ['text' => 'Tomorrow.', 'createdAt' => 'tomorrow']],
                [
                    'uri' => 'at://did:plc:other234567abcdefghijklm/app.bsky.feed.post/3m6other2222',
                    'value' => [
                        'text' => 'Not Carol.',
                        'createdAt' => '2026-11-24T10:00:00Z',
                    ],
                ],
                [
                    'uri' => self::POSTS . '../evil',
                    'value' => ['text' => 'Evil.', 'createdAt' => '2026-11-24T10:00:00Z'],
                ],
                [
                    'uri' => self::POSTS . '3m6today22222',
                    'value' => [
                        'text' => 'Today.',
                        'createdAt' => '2026-11-24T09:00:00+01:00',
                    ],
                ],
            ],
        ]);

        static::assertSame(
            ['Today.'],
            array_map(static fn(Post $post): string => $post->text, $this->reader->latestPosts($this->carol, count: 3)),
        );
    }

    /**
     * A PDS may hold records longer than the lexicon of Bluesky allows: they go into the props of the card and the
     * session, cut to its limits, in graphemes.
     *
     * @see https://github.com/bluesky-social/atproto/blob/main/lexicons/app/bsky/feed/post.json
     * @see https://github.com/bluesky-social/atproto/blob/main/lexicons/app/bsky/actor/profile.json
     */
    public function testTextsLongerThanTheLexiconAllowsAreCutToItsLimits(): void
    {
        FakeAtProtoNetwork::publish(self::RECORD, ['value' => ['displayName' => str_repeat('👩‍💻', times: 100)]]);
        FakeAtProtoNetwork::publish(self::PDS
        . '/xrpc/com.atproto.repo.listRecords?repo=did:plc:carol234567abcdefghijklm&collection=app.bsky.feed.post&limit=10', [
            'records' => [[
                'uri' => self::POSTS . '3m6long222222',
                'value' => ['text' => str_repeat('é', times: 5000), 'createdAt' => '2026-11-24T10:00:00Z'],
            ]],
        ]);

        static::assertSame(str_repeat('👩‍💻', times: 64), $this->reader->read($this->carol)->displayName);
        static::assertSame(
            str_repeat('é', times: 300),
            $this->reader->latestPosts($this->carol, count: 3)[0]->text ?? null,
        );
    }

    public function testAnUnreachablePdsGivesNeitherNameNorAvatar(): void
    {
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');

        $profile = $this->reader->read($this->carol);

        static::assertNull($profile->displayName);
        static::assertNull($profile->avatar);
        static::assertSame([], $this->reader->latestPosts($this->carol, count: 3));
    }
}
