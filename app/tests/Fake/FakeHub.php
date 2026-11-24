<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\TokenFactoryInterface;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

/**
 * The Mercure hub of the tests: it keeps the updates instead of sending them to FrankenPHP, and leaves the tokens and
 * the cookie to the configured hub. Its state is static, like the fake network, as the kernel restarts between the
 * requests of a test.
 */
#[AsDecorator('mercure.hub.default')]
final class FakeHub implements HubInterface
{
    /** @var list<Update> */
    private static array $updates = [];

    public function __construct(
        #[AutowireDecorated]
        private readonly HubInterface $hub,
    ) {}

    public static function reset(): void
    {
        self::$updates = [];
    }

    /**
     * @return list<Update> the updates published since the last reset, in order
     */
    public static function updates(): array
    {
        return self::$updates;
    }

    #[\Override]
    public function getPublicUrl(): string
    {
        return $this->hub->getPublicUrl();
    }

    #[\Override]
    public function getFactory(): ?TokenFactoryInterface
    {
        return $this->hub->getFactory();
    }

    #[\Override]
    public function publish(Update $update): string
    {
        self::$updates[] = $update;

        return 'urn:uuid:fake-update-' . \count(self::$updates);
    }

    #[\Override]
    public function getProtocolVersion(): ProtocolVersion
    {
        return $this->hub->getProtocolVersion();
    }

    #[\Override]
    public function getCookieName(): string
    {
        return $this->hub->getCookieName();
    }
}
