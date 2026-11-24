<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Fake\FakeAtProtoNetwork;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReturningVisitorTest extends WebTestCase
{
    use SignsInThroughTheFakeProvider;

    /** Browsers refuse a cookie for "localhost": the languages share a cookie on a domain of two labels. */
    private const string SITE = 'http://rssbase.localhost';
    private const string FRENCH_SITE = 'http://fr.rssbase.localhost';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
    }

    public function testABrowserThatSignedInIsNoLongerToldAboutThePasswordInEitherLanguageEvenAfterSigningOut(): void
    {
        $client = static::createClient();
        $client->request('GET', self::SITE . '/login');
        self::assertSelectorExists('[data-test="no-password"]');

        self::answer(
            $client,
            self::submitHandle($client, FakeAtProtoNetwork::ALICE, self::FRENCH_SITE),
            FakeAtProtoNetwork::ALICE_DID,
        );
        $client->submitForm('Se déconnecter');

        $client->request('GET', self::SITE . '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="no-password"]');
    }
}
