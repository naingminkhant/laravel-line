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
     * @param  list<array{message: string, property: string|null}>  $details  LINE's list of problems, for example
     *                                                                        one entry per invalid field.
     */
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $error = null,
        public readonly ?string $errorDescription = null,
        public readonly ?Response $response = null,
        ?Throwable $previous = null,
        public readonly array $details = [],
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
        $details = self::details($response->json('details'));

        $message = sprintf('LINE API request failed with HTTP status %d', $response->status());

        if ($error !== null) {
            $message .= ': '.$error;
        }

        if ($description !== null) {
            $message .= ' ('.$description.')';
        }

        $message .= '.';

        if ($details !== []) {
            $message .= ' Details: '.implode('; ', array_map(
                static fn (array $detail): string => $detail['property'] !== null
                    ? $detail['property'].': '.$detail['message']
                    : $detail['message'],
                $details,
            )).'.';
        }

        return new self($message, $response->status(), $error, $description, $response, details: $details);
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

    /**
     * LINE's "details" list (Messaging API errors), keeping only well-formed entries.
     *
     * @return list<array{message: string, property: string|null}>
     */
    private static function details(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $details = [];

        foreach ($value as $detail) {
            if (! is_array($detail)) {
                continue;
            }

            $message = self::text($detail['message'] ?? null);

            if ($message !== null) {
                $details[] = ['message' => $message, 'property' => self::text($detail['property'] ?? null)];
            }
        }

        return $details;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
