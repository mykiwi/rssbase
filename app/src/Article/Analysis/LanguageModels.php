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
 * The language models that analyze the articles, in the order RssBase asks them: Mistral, then OpenRouter when Mistral
 * refuses or does not answer (config/packages/ai.yaml). A platform without its key is never asked. The free offers
 * limit the requests per second: the limiter "language_models" spaces them, per platform.
 *
 * Not the FailoverPlatform of Symfony AI: it asks each platform for the same model, and it misses the errors of an API,
 * which come when the result is read.
 */
final readonly class LanguageModels
{
    public const string MISTRAL_MODEL = 'ministral-8b-2512';

    public const string OPENROUTER_MODEL = 'google/gemma-4-26b-a4b-it:free';

    /**
     * The JSON of an answer holds two short texts at most.
     */
    private const int MAX_OUTPUT_TOKENS = 400;

    // The switch, then the platforms and their keys, one pair per platform.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        #[Autowire(env: 'bool:ARTICLE_ANALYSIS')]
        private bool $enabled,
        #[Autowire(service: 'ai.platform.mistral')]
        private PlatformInterface $mistral,
        #[Autowire(service: 'ai.platform.openrouter')]
        private PlatformInterface $openRouter,
        #[Autowire(env: 'MISTRAL_API_KEY')]
        #[\SensitiveParameter]
        private string $mistralKey,
        #[Autowire(env: 'OPENROUTER_API_KEY')]
        #[\SensitiveParameter]
        private string $openRouterKey,
        #[Target('language_models')]
        private RateLimiterFactoryInterface $limiter,
        private LoggerInterface $logger,
    ) {}

    /**
     * Whether the analyses are on, and a platform has its key: otherwise RssBase queues no analysis. An empty key in the
     * environment does not turn them off once the keys are in the vault: Symfony reads the vault for a variable whose
     * value is empty. ARTICLE_ANALYSIS=0 does.
     */
    public function isConfigured(): bool
    {
        return $this->enabled && [] !== $this->routes();
    }

    /**
     * @return ?Answered null when no model gave an answer in the form asked for
     */
    public function analyze(MessageBag $messages): ?Answered
    {
        foreach ($this->routes() as [$name, $platform, $model]) {
            $this->limiter->create($name)->reserve()->wait();

            try {
                $result = $platform->invoke($model, $messages, [
                    'response_format' => AnalysisPrompt::responseFormat(),
                    PlatformOptions::MAX_OUTPUT_TOKENS => self::MAX_OUTPUT_TOKENS,
                    'temperature' => 0.2,
                ]);
                $answer = AnalysisAnswer::fromArray(self::decoded($result));
            } catch (PlatformException|HttpClientException|InvalidAnswer $exception) {
                // The class of the error only: the message of an API may repeat the article.
                $this->logger->warning('A language model did not analyze an article.', [
                    'platform' => $name,
                    'model' => $model,
                    'error' => $exception::class,
                ]);

                continue;
            }

            return new Answered($answer, $name, $model, self::tokens($result->getMetadata()->get('token_usage')));
        }

        return null;
    }

    /**
     * @return list<array{string, PlatformInterface, non-empty-string}> the name, the platform and the model of each
     *                                                                 platform that has its key, in order
     */
    private function routes(): array
    {
        $routes = [];
        if ('' !== $this->mistralKey) {
            $routes[] = ['mistral', $this->mistral, self::MISTRAL_MODEL];
        }

        if ('' !== $this->openRouterKey) {
            $routes[] = ['openrouter', $this->openRouter, self::OPENROUTER_MODEL];
        }

        return $routes;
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
