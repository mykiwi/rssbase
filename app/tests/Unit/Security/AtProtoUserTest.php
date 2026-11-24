<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\AtProto\Cid;
use App\AtProto\HttpsUrl;
use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\Security\AtProtoUser;
use App\Tests\Fake\FakeAtProtoNetwork;
use PHPUnit\Framework\TestCase;

/**
 * The user lives serialized in the session, for up to 90 days without a visit: a session opened by an earlier
 * version of the class must still load.
 */
final class AtProtoUserTest extends TestCase
{
    public function testAUserComesBackFromTheSessionAsItWent(): void
    {
        $user = new AtProtoUser(
            Did::fromString(FakeAtProtoNetwork::ALICE_DID),
            Handle::fromString(FakeAtProtoNetwork::ALICE),
            Cid::tryFrom(FakeAtProtoNetwork::ALICE_AVATAR_CID),
            canWrite: true,
            displayName: 'Alice',
        );

        static::assertEquals($user, self::unserializeUser(serialize($user)));
    }

    /**
     * Until 2026-11-24, the user held the address of the avatar on the PDS, in "avatarUrl".
     */
    public function testASessionThatHoldsTheAddressOfTheAvatarOnThePdsKeepsItsCid(): void
    {
        $legacy = \sprintf(
            'O:%d:"%s":4:{s:3:"did";%ss:6:"handle";%ss:9:"avatarUrl";%ss:8:"canWrite";b:1;}',
            \strlen(AtProtoUser::class),
            AtProtoUser::class,
            serialize(Did::fromString(FakeAtProtoNetwork::ALICE_DID)),
            serialize(Handle::fromString(FakeAtProtoNetwork::ALICE)),
            serialize(HttpsUrl::fromString(
                FakeAtProtoNetwork::PDS
                . '/xrpc/com.atproto.sync.getBlob?did='
                . urlencode(FakeAtProtoNetwork::ALICE_DID)
                . '&cid='
                . FakeAtProtoNetwork::ALICE_AVATAR_CID,
            )),
        );

        $user = self::unserializeUser($legacy);

        static::assertSame(FakeAtProtoNetwork::ALICE_DID, $user->did->value);
        static::assertSame(FakeAtProtoNetwork::ALICE_AVATAR_CID, $user->avatar?->value);
        static::assertTrue($user->canWrite);
        // Read from the profile at the next login.
        static::assertNull($user->displayName);
    }

    private static function unserializeUser(string $serialized): AtProtoUser
    {
        return self::asUser(unserialize($serialized, ['allowed_classes' => true]));
    }

    private static function asUser(mixed $value): AtProtoUser
    {
        static::assertInstanceOf(AtProtoUser::class, $value);

        return $value;
    }
}
