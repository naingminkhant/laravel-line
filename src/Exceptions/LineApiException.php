<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/**
 * LINE answered with an error, or with a body this package cannot read.
 */
final class LineApiException extends RuntimeException implements LineException
{
    /**
     * @param  int  $status  The HTTP status code of LINE's response.
     * @param  string|null  $error  LINE's error code, for example "invalid_grant".
     * @param  string|null  $errorDescription  LINE's explanation of the error.
     * @param  Response|null  $response  LINE's full response.
     */
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $error = null,
        public readonly ?string $errorDescription = null,
        public readonly ?Response $response = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /**
     * Build the exception from a failed LINE response.
     */
    public static function fromResponse(Response $response): self
    {
        $error = self::text($response->json('error'));
        $description = self::text($response->json('error_description')) ?? self::text($response->json('message'));

        $message = sprintf('LINE API request failed with HTTP status %d', $response->status());

        if ($error !== null) {
            $message .= ': '.$error;
        }

        if ($description !== null) {
            $message .= ' ('.$description.')';
        }

        return new self($message.'.', $response->status(), $error, $description, $response);
    }

    /**
     * Build the exception for a successful response whose body is not what LINE documents.
     */
    public static function unexpectedResponse(Response $response, ?Throwable $previous = null): self
    {
        return new self(
            sprintf('LINE API returned an unexpected response (HTTP status %d).', $response->status()),
            $response->status(),
            response: $response,
            previous: $previous,
        );
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
