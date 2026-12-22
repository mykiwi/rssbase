<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The generateContent method of the Gemini API, as the analyses of the articles (App\Article\Analysis\) and the
 * suggestions of categories (App\Subscription\Suggestion\) call it: the client of the language models answers through
 * it in the tests. A test gives the answer of a model; a model
 * without one answers that the article is editorial, with nothing to add. FakeOutages makes an API refuse or not
 * answer, as for any host.
 */
final class FakeLanguageModels
{
    public const array EDITORIAL = [
        'kind' => 'editorial',
        'clickbait' => false,
        'suggested_title' => null,
        'question' => false,
        'short_answer' => null,
    ];

    /**
     * @var array<string, string> the content of the answer of each model
     */
    private static array $answers = [];

    /**
     * @var list<JsonObject> the body of each request, in order
     */
    private static array $requests = [];

    /**
     * @var list<string> the model of each request, which the address names
     */
    private static array $models = [];

    public static function reset(): void
    {
        self::$answers = [];
        self::$requests = [];
        self::$models = [];
    }

    /**
     * @param array<string, mixed>|string $answer an array is sent as JSON, a string as it is
     */
    public static function answer(string $model, array|string $answer): void
    {
        self::$answers[$model] = \is_array($answer) ? json_encode($answer, \JSON_THROW_ON_ERROR) : $answer;
    }

    /**
     * @return list<JsonObject>
     */
    public static function requests(): array
    {
        return self::$requests;
    }

    /**
     * @return list<string>
     */
    public static function models(): array
    {
        return self::$models;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options): MockResponse
    {
        $body = JsonObject::fromJson(\is_string($options['body'] ?? null) ? $options['body'] : '');
        self::$requests[] = $body;
        $match = [];
        $model = preg_match('{/models/([^/:]+):generateContent$}', (string) parse_url($url, \PHP_URL_PATH), $match)
            ? $match[1]
            : '';
        self::$models[] = $model;

        $outage = FakeOutages::answer($url);
        if (null !== $outage) {
            return $outage;
        }

        return new MockResponse(
            json_encode(
                [
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [[
                                'text' => self::$answers[$model] ?? json_encode(self::EDITORIAL, \JSON_THROW_ON_ERROR),
                            ]],
                        ],
                        'finishReason' => 'STOP',
                        'index' => 0,
                    ]],
                    'usageMetadata' => [
                        'promptTokenCount' => 900,
                        'candidatesTokenCount' => 60,
                        'totalTokenCount' => 960,
                    ],
                    'modelVersion' => $model,
                ],
                \JSON_THROW_ON_ERROR,
            ),
            ['http_code' => 200, 'response_headers' => ['content-type' => 'application/json']],
        );
    }
}
