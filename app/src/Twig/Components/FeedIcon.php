<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ImageAddress;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * The icon of a feed, through the relay of RssBase. A feed without icon, or whose site does not serve it, gets the
 * neutral one.
 */
#[AsTwigComponent]
final class FeedIcon
{
    public ?string $url = null;

    /** 16 pixels instead of 20, as tall as a line of the address of an article. */
    public bool $small = false;

    public function __construct(
        private readonly ImageAddress $images,
    ) {}

    public function getSource(): ?string
    {
        return null === $this->url ? null : $this->images->icon($this->url);
    }
}
