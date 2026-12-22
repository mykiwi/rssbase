<?php

declare(strict_types=1);

namespace App\LanguageModel;

use Psr\Log\LoggerInterface;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\MessageInterface;
use Symfony\AI\Platform\Message\SystemMessage;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\PlatformOptions;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\AI\Platform\Result\RawHttpResult;
use Symfony\AI\Platform\TokenUsage\TokenUsage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * The language model that RssBase asks: Gemma 4 on the Gemini API of Google (config/packages/ai.yaml), free of charge.
 * Its quota limits the input tokens per minute: the limiter "language_models" spaces the requests of all its uses, the
 * analyses of the articles (App\Article\Analysis\) and the categories suggested for a feed
 * (App\Subscription\Suggestion\).
 */
final readonly class LanguageModels
{
    public const string MODEL = 'gemma-4-26b-a4b-it';

    /**
     * The JSON of an answer holds a few short texts at most.
     */
    private const int MAX_OUTPUT_TOKENS = 400;

    private const string PLATFORM = 'gemini';

    public function __construct(
        #[Autowire(env: 'bool:ARTICLE_ANALYSIS')]
        private bool $enabled,
        #[Autowire(service: 'ai.platform.gemini')]
        private PlatformInterface $gemini,
        #[Autowire(env: 'GEMINI_API_KEY')]
        #[\SensitiveParameter]
        private string $geminiKey,
        #[Target('language_models')]
        private RateLimiterFactoryInterface $limiter,
        private LoggerInterface $logger,
    ) {}

    /**
     * Whether the model is on, and the platform has its key: otherwise RssBase asks it nothing. An empty key in the
     * environment does not turn it off once the key is in the vault: Symfony reads the vault for a variable whose value
     * is empty. ARTICLE_ANALYSIS=0 does, for every use of the model.
     */
    public function isConfigured(): bool
    {
        return $this->enabled && '' !== $this->geminiKey;
    }

    /**
     * Asks the model, and gives the call whether it answered or not: its answer is null when the model gave none in the
     * form asked for.
     *
     * @template T of object
     *
     * @param array<string, mixed> $responseFormat the JSON schema of the answer, in the option response_format of
     *                                             Symfony AI
     * @param \Closure(mixed): T $read reads the decoded JSON of the answer, and throws InvalidAnswer when it is not in
     *                                 the form asked for
     *
     * @return ModelCall<T>
     */
    public function ask(MessageBag $messages, array $responseFormat, \Closure $read): ModelCall
    {
        $options = [
            'response_format' => $responseFormat,
            PlatformOptions::MAX_OUTPUT_TOKENS => self::MAX_OUTPUT_TOKENS,
            'temperature' => 0.2,
            // The answer needs no reasoning: "minimal" turns the thinking of Gemma 4 off.
            // @see https://gemma.ai/deployment/gemini-api/
            'thinkingConfig' => ['thinkingLevel' => 'minimal'],
        ];
        $request = ['model' => self::MODEL, 'messages' => self::plain($messages), ...$options];

        $this->limiter->create(self::PLATFORM)->reserve()->wait();

        $start = hrtime(true);
        $result = null;
        $answer = null;
        $error = null;
        try {
            $result = $this->gemini->invoke(self::MODEL, $messages, $options);
            $answer = $read(self::decoded($result));
        } catch (PlatformException|HttpClientException|InvalidAnswer $exception) {
            $error = $exception;
        }

        $durationMs = (int) ((hrtime(true) - $start) / 1_000_000);
        [$status, $response] = self::received($result);
        if (null !== $error) {
            // The class of the error only: the message of an API may repeat what RssBase sent.
            $this->logger->warning('A language model gave no answer in the form asked for.', [
                'platform' => self::PLATFORM,
                'model' => self::MODEL,
                'error' => $error::class,
                'status' => $status,
            ]);
        }

        return new ModelCall(
            self::PLATFORM,
            self::MODEL,
            $request,
            $status,
            $response,
            $answer,
            null === $error ? null : $error::class . ': ' . $error->getMessage(),
            null === $answer || null === $result ? null : self::tokens($result->getMetadata()->get('token_usage')),
            $durationMs,
        );
    }

    /**
     * The messages as RssBase asks them: a role and a text each.
     *
     * @return list<array{role: string, content: ?string}>
     */
    private static function plain(MessageBag $messages): array
    {
        return array_map(static fn(MessageInterface $message): array => [
            'role' => $message->getRole()->value,
            'content' => match (true) {
                $message instanceof SystemMessage => (string) $message->getContent(),
                $message instanceof UserMessage => $message->asText(),
                default => null,
            },
        ], array_values($messages->getMessages()));
    }

    /**
     * The HTTP status and the body of the answer of the API, the answer of an error too.
     *
     * @return array{?int, ?string} nulls when the API did not answer
     */
    private static function received(?DeferredResult $result): array
    {
        $raw = $result?->getRawResult();
        if (!$raw instanceof RawHttpResult) {
            return [null, null];
        }

        try {
            $response = $raw->getObject();

            return [$response->getStatusCode(), $response->getContent(throw: false)];
        } catch (HttpClientException) {
            return [null, null];
        }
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
