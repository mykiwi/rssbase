<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Security\AtProtoUser;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class WritePermissionTest extends WebTestCase
{
    use SignsInThroughTheFakeProvider;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        $this->client = static::createClient();
    }

    public function testAnAccountGrantedTheRequestedScopeCanWrite(): void
    {
        $this->signIn();

        static::assertTrue(self::signedInUser()->canWrite);
    }

    public function testAProviderThatGrantsOneOfTheRssBaseCollectionsGrantsNoWrite(): void
    {
        FakeAuthorizationServer::grantOnly('atproto repo:io.rssbase.feed.subscription');
        $this->signIn();

        static::assertFalse(self::signedInUser()->canWrite);
    }

    private function signIn(): void
    {
        self::answer(
            $this->client,
            self::submitHandle($this->client, FakeAtProtoNetwork::ALICE),
            FakeAtProtoNetwork::ALICE_DID,
        );
    }

    private static function signedInUser(): AtProtoUser
    {
        $tokenStorage = self::getContainer()->get(TokenStorageInterface::class);
        static::assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
        $user = $tokenStorage->getToken()?->getUser();
        static::assertInstanceOf(AtProtoUser::class, $user);

        return $user;
    }
}
