<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\Profile;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\AtProto\Identity\Identity;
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
        static::assertSame(
            self::PDS . '/xrpc/com.atproto.sync.getBlob?did=did%3Aplc%3Acarol234567abcdefghijklm&cid=' . self::CID,
            $profile->avatarUrl($this->carol)?->value,
        );
    }

    public function testAProfileWithoutAvatarHasNoImage(): void
    {
        FakeAtProtoNetwork::publish(self::RECORD, ['value' => [
            '$type' => 'app.bsky.actor.profile',
            'displayName' => 'Carol',
        ]]);

        $profile = $this->reader->read($this->carol);

        static::assertSame('Carol', $profile->displayName);
        static::assertNull($profile->avatarUrl($this->carol));
    }

    public function testAnAvatarReferenceThatIsNotACidHasNoImage(): void
    {
        FakeAtProtoNetwork::publish(self::RECORD, ['value' => ['avatar' => ['ref' => ['$link' => '../../evil?x=']]]]);

        static::assertNull($this->reader->read($this->carol)->avatar);
    }

    public function testAnUnreachablePdsGivesNeitherNameNorAvatar(): void
    {
        FakeAtProtoNetwork::makeUnreachable('pds.fake.test');

        $profile = $this->reader->read($this->carol);

        static::assertNull($profile->displayName);
        static::assertNull($profile->avatar);
    }
}
