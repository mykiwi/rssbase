<?php

declare(strict_types=1);

namespace App\Command;

use App\Feed\FeedAddress;
use App\Repository\ArticleAnalysisRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:feed:analysis',
    description: 'Turns on or off the analysis of the new articles of a feed by a language model',
    help: 'The feed must be known to RssBase: <info>bin/console app:feed:analysis on https://example.com/feed.xml</info>',
)]
final readonly class FeedAnalysisCommand
{
    public function __construct(
        private ArticleAnalysisRepository $analyses,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'on or off', suggestedValues: ['on', 'off'])]
        string $state,
        #[Argument(description: 'The address of the feed')]
        string $address,
    ): int {
        if (!\in_array($state, ['on', 'off'], strict: true)) {
            $io->error('The state is "on" or "off".');

            return Command::INVALID;
        }

        $feed = FeedAddress::tryFrom($address);
        if (null === $feed || !$this->analyses->turnAnalysis($feed->recordKey(), 'on' === $state)) {
            $io->error('RssBase does not know this feed.');

            return Command::FAILURE;
        }

        $io->success("The analysis of the feed is {$state}.");

        return Command::SUCCESS;
    }
}
