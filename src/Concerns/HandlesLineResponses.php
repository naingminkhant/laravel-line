<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Concerns;

use Arga\LaravelLine\Exceptions\LineApiException;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use LogicException;

/**
 * Response handling shared by the LINE clients.
 *
 * @internal
 */
trait HandlesLineResponses
{
    /**
     * Throw for an error response, then turn the JSON body into a result object.
     *
     * @template TData
     *
     * @param  Closure(array<array-key, mixed>): TData  $factory
     * @return TData
     *
     * @throws LineApiException
     */
    private function parse(Response $response, Closure $factory): mixed
    {
        $this->ensureSuccessful($response);

        return $this->decode($response, $factory);
    }

    /**
     * Turn the JSON body into a result object.
     *
     * @template TData
     *
     * @param  Closure(array<array-key, mixed>): TData  $factory
     * @return TData
     *
     * @throws LineApiException When the body is not the JSON object LINE documents.
     */
    private function decode(Response $response, Closure $factory): mixed
    {
        $data = $response->json();

        if (! is_array($data)) {
            throw LineApiException::unexpectedResponse($response);
        }

        try {
            return $factory($data);
        } catch (InvalidArgumentException $e) {
            throw LineApiException::unexpectedResponse($response, $e);
        }
    }

    /**
     * @throws LineApiException
     */
    private function ensureSuccessful(Response $response): void
    {
        if ($response->failed()) {
            throw LineApiException::fromResponse($response);
        }
    }

    /**
     * Laravel's client returns a promise only in async mode, which these clients never turn on.
     */
    private function sent(Response|PromiseInterface $response): Response
    {
        if ($response instanceof PromiseInterface) {
            throw new LogicException('LINE API requests must be synchronous. Do not call async() in http().');
        }

        return $response;
    }
}
