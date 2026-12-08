<?php

declare(strict_types=1);

namespace App\Article\Analysis;

/**
 * The answer of the language model, and what it cost.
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
