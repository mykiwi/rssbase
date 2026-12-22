<?php

declare(strict_types=1);

namespace App\LanguageModel;

/**
 * A request to a language model, and what came back (LanguageModels::ask): the answer when it has the form asked for,
 * and what the caller may keep of the call.
 *
 * @template-covariant T of object
 */
final readonly class ModelCall
{
    /**
     * @param array<string, mixed> $request the body of the chat completion, as RssBase asked it
     * @param ?int $status the HTTP status of the answer; null when the API did not answer
     * @param ?string $response the body of the answer, as the API sent it
     * @param ?T $answer
     * @param ?string $error the class and the message of the error, when the call gave no answer in the form asked for
     */
    // The request, the answer and what they cost, one per column of language_model_call.
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public string $platform,
        public string $model,
        public array $request,
        public ?int $status,
        public ?string $response,
        public ?object $answer,
        public ?string $error,
        public ?int $tokens,
        public int $durationMs,
    ) {}
}
