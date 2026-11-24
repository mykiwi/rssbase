<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\Identity\Did;
use App\AtProto\Identity\Handle;
use App\AtProto\Identity\Identity;
use App\AtProto\OAuth\AuthorizationServerLocator;
use App\AtProto\OAuth\ClientIdentity;
use App\AtProto\OAuth\OAuthClient;
use App\AtProto\OAuth\State;
use App\AtProto\OAuth\TokenSet;
use Symfony\Component\Routing\RequestContext;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The tokens of Alice, obtained from the fake authorization server as a loopback client obtains them, for the tests
 * that write in her repository without a browser.
 */
final class FakeTokens
{
    public static function ofAlice(
        HttpClientInterface $http,
        string $scope = 'atproto repo:io.rssbase.feed.subscription',
    ): TokenSet {
        $client = new OAuthClient(
            $http,
            new ClientIdentity('', $scope, 'RssBase', new RequestContext(host: 'rssbase.example')),
        );
        $server = new AuthorizationServerLocator($http)->forPds(FakeAtProtoNetwork::pds());
        $alice = new Identity(
            Did::fromString(FakeAtProtoNetwork::ALICE_DID),
            Handle::fromString(FakeAtProtoNetwork::ALICE),
            FakeAtProtoNetwork::pds(),
        );
        $pushed = $client->authorize($server, new State('state-1'), $alice);
        $query = [];
        parse_str(
            (string) parse_url(
                FakeAuthorizationServer::answer($pushed->redirectUrl->value, FakeAtProtoNetwork::ALICE_DID),
                \PHP_URL_QUERY,
            ),
            $query,
        );

        return $client->exchangeCode($pushed->pending, \is_string($query['code'] ?? null) ? $query['code'] : '');
    }
}
