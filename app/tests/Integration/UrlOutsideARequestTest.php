<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * A console command or a worker has no request to take the domain from: its URLs are on the site of DEFAULT_URI.
 */
final class UrlOutsideARequestTest extends KernelTestCase
{
    private string $defaultUri;

    protected function setUp(): void
    {
        $this->defaultUri = $_ENV['DEFAULT_URI'];
    }

    protected function tearDown(): void
    {
        self::useDefaultUri($this->defaultUri);

        parent::tearDown();
    }

    public function testAUrlGeneratedOutsideARequestIsOnTheSiteOfTheDefaultUri(): void
    {
        self::useDefaultUri('https://rssbase.example');
        $router = self::getContainer()->get(UrlGeneratorInterface::class);
        static::assertInstanceOf(UrlGeneratorInterface::class, $router);

        $this->assertHomesAreOnTheSiteOfTheDefaultUri($router);

        // A worker resets the services after each message, the request context included.
        $resetter = self::getContainer()->get('services_resetter');
        static::assertInstanceOf(ResetInterface::class, $resetter);
        $resetter->reset();

        $this->assertHomesAreOnTheSiteOfTheDefaultUri($router);
    }

    private function assertHomesAreOnTheSiteOfTheDefaultUri(UrlGeneratorInterface $router): void
    {
        static::assertSame('https://rssbase.example/', $router->generate(
            'home',
            ['_locale' => 'en'],
            UrlGeneratorInterface::ABSOLUTE_URL,
        ));
        static::assertSame('https://fr.rssbase.example/', $router->generate(
            'home',
            ['_locale' => 'fr'],
            UrlGeneratorInterface::ABSOLUTE_URL,
        ));
    }

    private static function useDefaultUri(string $defaultUri): void
    {
        $_ENV['DEFAULT_URI'] = $defaultUri;
        $_SERVER['DEFAULT_URI'] = $defaultUri;
    }
}
