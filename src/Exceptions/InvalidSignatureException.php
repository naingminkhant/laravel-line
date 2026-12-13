<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A webhook request has no X-Line-Signature header (400), or the signature does not match the body (401).
 *
 * Laravel turns it into a response with that status and, like any HTTP exception, does not log it.
 */
final class InvalidSignatureException extends HttpException implements LineException
{
    public static function missing(): self
    {
        return new self(400, 'The X-Line-Signature header is missing.');
    }

    public static function invalid(): self
    {
        return new self(401, 'The X-Line-Signature header does not match the request body.');
    }
}
