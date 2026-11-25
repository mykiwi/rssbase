<?php

declare(strict_types=1);

namespace App\Article;

use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The address of an image or of an icon on the relay of RssBase (App\Controller\ImageController). The relay fetches
 * only the addresses that RssBase signed: no one can make it fetch another.
 */
final readonly class ImageAddress
{
    /**
     * The signature expires at the end of the fifth week that follows the current one: an address stays the same for
     * a week, and the browser keeps the image in its cache.
     */
    private const int WEEK = 604_800;
    private const int WEEKS = 5;

    public function __construct(
        private UrlGeneratorInterface $urls,
        private UriSigner $signer,
        private ClockInterface $clock,
    ) {}

    public function image(string $url): string
    {
        return $this->signed(['url' => $url]);
    }

    /**
     * An icon that the site does not serve becomes the neutral icon.
     */
    public function icon(string $url): string
    {
        return $this->signed(['url' => $url, 'icon' => '1']);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function signed(array $parameters): string
    {
        $week = intdiv($this->clock->now()->getTimestamp(), self::WEEK);

        return $this->signer->sign($this->urls->generate('image', $parameters), ($week + self::WEEKS) * self::WEEK);
    }
}
