<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Article\Analysis\LanguageModels;
use App\Repository\ArticleAnalysisRepository;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * On the screen "Edit" of a feed, for the accounts of ADMIN_DIDS: whether a language model analyzes the new articles of
 * the feed (App\Article\Analysis\), and the button that turns it on or off (App\Controller\FeedAnalysisController).
 */
#[AsTwigComponent]
final class FeedAnalysisSwitch
{
    public string $feedKey = '';

    public function __construct(
        private readonly ArticleAnalysisRepository $analyses,
        private readonly LanguageModels $models,
    ) {}

    /**
     * @return ?bool null when RssBase does not know the feed
     */
    public function isOn(): ?bool
    {
        return $this->analyses->isAnalysisOn($this->feedKey);
    }

    public function isConfigured(): bool
    {
        return $this->models->isConfigured();
    }
}
