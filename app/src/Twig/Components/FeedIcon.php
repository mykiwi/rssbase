<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\ImageAddress;
use App\Feed\Icon\SiteIcons;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * The icon of a feed, or of a site that an article links to, through the relay of RssBase. A feed without icon, or
 * whose site does not serve it, gets the neutral one.
 */
#[AsTwigComponent]
final class FeedIcon
{
    public ?string $url = null;

    /** The origin of a site that an article links to (App\Article\LinkedSite), instead of $url. */
    public ?string $site = null;

    /** 16 pixels instead of 20, as tall as a line of the address of an article. */
    public bool $small = false;

    public function __construct(
        private readonly ImageAddress $images,
        private readonly SiteIcons $siteIcons,
    ) {}

    public function getSource(): ?string
    {
        $url = null === $this->site ? $this->url : $this->siteIcons->of($this->site);

        return null === $url ? null : $this->images->icon($url);
    }
}
