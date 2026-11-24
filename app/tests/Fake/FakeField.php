<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use App\AtProto\JsonObject;

/**
 * What the fake servers read in the forms and the tokens they receive.
 */
final class FakeField
{
    /**
     * @return string the string of the field, or an empty one when the field holds no string
     */
    public static function text(JsonObject $fields, string $name): string
    {
        return $fields->string($name) ?? '';
    }

    /**
     * @param array<string, mixed> $options the options of an HTTP request, as the mock client gives them
     *
     * @return ?string the value of the header, without its name
     */
    public static function header(array $options, string $name): ?string
    {
        $headers = new JsonObject(
            \is_array($options['normalized_headers'] ?? null) ? $options['normalized_headers'] : [],
        );
        $line = $headers->strings(strtolower($name))[0] ?? '';

        return '' === $line ? null : trim(substr($line, offset: \strlen($name) + 1));
    }
}
