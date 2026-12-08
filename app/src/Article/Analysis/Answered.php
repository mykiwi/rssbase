<?php

declare(strict_types=1);

namespace App\Article\Analysis;

/**
 * The answer of the first language model that answered, and what it cost.
 */
final readonly class Answered
{
    public function __construct(
        public AnalysisAnswer $answer,
        public string $platform,
        public string $model,
        public ?int $tokens,
    ) {}
}
