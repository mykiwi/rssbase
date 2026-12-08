<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomePageTest extends WebTestCase
{
    public function testHomePagePresentsTheReader(): void
    {
        $client = static::createClient();
        $client->request('GET', uri: '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', text: 'Open Source RSS Reader for an open internet using Atmosphere');
        self::assertSelectorTextSame(
            'h1 a[href="https://atmosphereaccount.com/"][target="_blank"]',
            text: 'Atmosphere',
        );
        self::assertSelectorTextSame('header nav > a[href="https://github.com/mykiwi/rssbase"]', text: 'Source code');
        self::assertSelectorTextSame('header nav > a:first-of-type', text: 'Changelog');
        self::assertSelectorTextSame('header nav > a:last-of-type', text: 'Social media');
        self::assertSelectorTextSame('main a[href="/login"]', text: 'Start');
    }

    public function testTheFrenchSubdomainServesTheFrenchPage(): void
    {
        $client = static::createClient();
        $client->request('GET', uri: 'http://localhost/');
        self::assertSelectorTextContains('header nav [aria-current="true"]', text: 'English');

        $client->clickLink('Français');

        self::assertResponseIsSuccessful();
        static::assertSame('http://fr.localhost/', $client->getRequest()->getUri());
        self::assertSelectorExists('html[lang="fr"]');
        self::assertSelectorTextSame('h1', text: 'Lecteur RSS Open Source pour un internet ouvert avec Atmosphere');
        self::assertSelectorTextContains('header nav [aria-current="true"]', text: 'Français');
        self::assertSelectorTextSame('main a[href="/login"]', text: 'Commencer');

        $client->clickLink('English');

        static::assertSame('http://localhost/', $client->getRequest()->getUri());
        self::assertSelectorExists('html[lang="en"]');
    }

    public function testTheLanguageLinksFollowTheDomainOfTheSite(): void
    {
        $client = static::createClient();
        $client->request('GET', uri: 'https://fr.rssbase.example/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="fr"]');

        $client->clickLink('English');

        static::assertSame('https://rssbase.example/', $client->getRequest()->getUri());
    }

    public function testSearchEnginesGetTheDescriptionAndTheSiteOfEachLanguage(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', uri: 'https://fr.rssbase.example/');

        static::assertStringStartsWith(
            'RssBase est un lecteur RSS open source sur AT Protocol.',
            $crawler->filter('meta[name="description"]')->attr('content') ?? '',
        );
        static::assertSame('https://fr.rssbase.example/', $crawler->filter('link[rel="canonical"]')->attr('href'));
        static::assertSame(
            [
                ['en',        'https://rssbase.example/'],
                ['fr',        'https://fr.rssbase.example/'],
                ['x-default', 'https://rssbase.example/'],
            ],
            $crawler->filter('link[rel="alternate"][hreflang]')->extract(['hreflang', 'href']),
        );
        static::assertSame(
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => 'RssBase',
                'url' => 'https://fr.rssbase.example/',
            ],
            json_decode($crawler->filter('script[type="application/ld+json"]')->text(), associative: true),
        );
    }

    public function testUnknownUrlIsNotFound(): void
    {
        $client = static::createClient();
        $client->request('GET', uri: '/does-not-exist');

        self::assertResponseStatusCodeSame(404);
    }
}
