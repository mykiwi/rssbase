<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RedactRequestQueryTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function addresses(): iterable
    {
        yield 'the authorization code of the OAuth callback' => [
            'http://localhost/oauth/callback?code=code-1&state=s&iss=i',
            'http://localhost/oauth/callback',
        ];
        yield 'the address of an image of the relay' => [
            'http://localhost/images?url=https%3A%2F%2Fblog.fake.test%2Fcat.png&_hash=h',
            'http://localhost/images',
        ];
        yield 'an address without a query' => ['http://localhost/articles', 'http://localhost/articles'];
    }

    #[DataProvider('addresses')]
    public function testTheRequestLoggerLeavesTheQueryOut(string $uri, string $logged): void
    {
        $logger = self::getContainer()->get('monolog.logger.request');
        static::assertInstanceOf(Logger::class, $logger);
        $handler = new TestHandler();
        $logger->pushHandler($handler);

        $logger->info('Matched route "{route}".', ['request_uri' => $uri, 'route' => 'image']);

        static::assertSame($logged, $handler->getRecords()[0]->context['request_uri']);
        static::assertSame('image', $handler->getRecords()[0]->context['route']);
    }
}
