<?php

declare(strict_types=1);

namespace App\Article\Analysis;

use Psr\Log\LoggerInterface;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\PlatformOptions;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\AI\Platform\TokenUsage\TokenUsage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * The language model that analyzes the articles: a free model of OpenRouter (config/packages/ai.yaml). The free offer
 * limits the requests per second: the limiter "language_models" spaces them.
 */
final readonly class LanguageModels
{
    public const string OPENROUTER_MODEL = 'google/gemma-4-26b-a4b-it:free';

    /**
     * The JSON of an answer holds two short texts at most.
     */
    private const int MAX_OUTPUT_TOKENS = 400;

    private const string PLATFORM = 'openrouter';

    public function __construct(
        #[Autowire(env: 'bool:ARTICLE_ANALYSIS')]
        private bool $enabled,
        #[Autowire(service: 'ai.platform.openrouter')]
        private PlatformInterface $openRouter,
        #[Autowire(env: 'OPENROUTER_API_KEY')]
        #[\SensitiveParameter]
        private string $openRouterKey,
        #[Target('language_models')]
        private RateLimiterFactoryInterface $limiter,
        private LoggerInterface $logger,
    ) {}

    /**
     * Whether the analyses are on, and the platform has its key: otherwise RssBase queues no analysis. An empty key in
     * the environment does not turn them off once the key is in the vault: Symfony reads the vault for a variable whose
     * value is empty. ARTICLE_ANALYSIS=0 does.
     */
    public function isConfigured(): bool
    {
        return $this->enabled && '' !== $this->openRouterKey;
    }

    /**
     * @return ?Answered null when the model gave no answer in the form asked for
     */
    public function analyze(MessageBag $messages): ?Answered
    {
        $this->limiter->create(self::PLATFORM)->reserve()->wait();

        try {
            $result = $this->openRouter->invoke(self::OPENROUTER_MODEL, $messages, [
                'response_format' => AnalysisPrompt::responseFormat(),
                PlatformOptions::MAX_OUTPUT_TOKENS => self::MAX_OUTPUT_TOKENS,
                'temperature' => 0.2,
            ]);
            $answer = AnalysisAnswer::fromArray(self::decoded($result));
        } catch (PlatformException|HttpClientException|InvalidAnswer $exception) {
            // The class of the error only: the message of an API may repeat the article.
            $this->logger->warning('A language model did not analyze an article.', [
                'platform' => self::PLATFORM,
                'model' => self::OPENROUTER_MODEL,
                'error' => $exception::class,
            ]);

            return null;
        }

        return new Answered(
            $answer,
            self::PLATFORM,
            self::OPENROUTER_MODEL,
            self::tokens($result->getMetadata()->get('token_usage')),
        );
    }

    /**
     * The JSON of the answer, which Symfony AI decodes, out of a block of Markdown if need be. For a bare value, such as
     * "promotion" or 42, symfony/ai-platform 1.0.0-BETA1 gives it to ObjectResult, which takes an object or an array
     * only: a TypeError (StructuredOutput\ResultConverter::convertTextToObject).
     *
     * @throws InvalidAnswer when the answer is a bare value
     */
    private static function decoded(DeferredResult $result): object|array
    {
        // The TypeError of the bare value only: remove it once Symfony AI throws one of its exceptions instead.
        // @mago-expect analysis:avoid-catching-error
        try {
            return $result->asObject();
        } catch (\TypeError $error) {
            throw new InvalidAnswer('The answer is not an object.', previous: $error);
        }
    }

    private static function tokens(mixed $usage): ?int
    {
        return $usage instanceof TokenUsage ? $usage->getTotalTokens() : null;
    }
}
