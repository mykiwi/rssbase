<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\OAuth;

use App\AtProto\OAuth\AuthorizationServerLocator;
use App\AtProto\OAuth\ClientIdentity;
use App\AtProto\OAuth\OAuthClient;
use App\AtProto\OAuth\State;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeAuthorizationServer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Routing\RequestContext;

/**
 * A provider that refuses the permissions on spaces still lets the account sign in, without them.
 */
final class SpaceScopeFallbackTest extends TestCase
{
    public function testAProviderThatRefusesTheSpacesIsAskedAgainWithoutThem(): void
    {
        FakeAtProtoNetwork::reset();
        FakeAuthorizationServer::store()->refusesSpaces = true;
        $http = new MockHttpClient(new FakeAtProtoNetwork());
        $server = new AuthorizationServerLocator($http)->forPds(FakeAtProtoNetwork::pds());
        $client = new OAuthClient(
            $http,
            new ClientIdentity(
                '',
                'atproto repo:* space:io.example.space?collection=*',
                'RssBase',
                new RequestContext(host: 'rssbase.example'),
            ),
        );

        $pushed = $client->authorize($server, new State('state-1'), identity: null);

        static::assertSame(
            'atproto repo:*',
            FakeAuthorizationServer::pushedRequest($pushed->redirectUrl->value)['scope'],
        );
    }
}
