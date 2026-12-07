<?php

declare(strict_types=1);

namespace App\Tests\Integration\Subscription;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\AtProto\OAuth\ClientIdentity;
use App\Repository\AccountRepository;
use App\Security\AuthorizationFlow;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeTokens;
use App\Tests\GetsServices;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * A request of Alice, signed in with every permission that RssBase asks for, for the services that write in her
 * account with the tokens of the session.
 *
 * @require-extends KernelTestCase
 */
trait SignsInAlice
{
    use GetsServices;

    private static function alice(): Did
    {
        return Did::fromString(FakeAtProtoNetwork::ALICE_DID);
    }

    private static function signInAlice(): void
    {
        self::service(AccountRepository::class)
            ->recordLogin(self::alice(), Handle::fromString(FakeAtProtoNetwork::ALICE));
        $scope = self::service(ClientIdentity::class)->scope->value;
        $tokens = FakeTokens::ofAlice(new MockHttpClient(new FakeAtProtoNetwork()), $scope);
        $session = new Session(new MockArraySessionStorage());
        self::service(AuthorizationFlow::class)->saveTokens($session, $tokens);
        $request = new Request();
        $request->setSession($session);
        self::service(RequestStack::class)->push($request);
    }
}
