<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Exceptions;

use InvalidArgumentException;

/**
 * A setting that the LINE call needs is empty.
 */
final class InvalidConfigurationException extends InvalidArgumentException implements LineException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf(
            'The LINE setting [laravel-line.%s] is empty. Set %s in your .env file.',
            $key,
            $env,
        ));
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function invalid(string $key, string $given, array $allowed): self
    {
        return new self(sprintf(
            'The LINE setting [laravel-line.%s] must be one of: %s; [%s] given.',
            $key,
            implode(', ', $allowed),
            $given,
        ));
    }
}
