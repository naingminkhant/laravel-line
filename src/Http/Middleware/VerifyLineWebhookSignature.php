<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Http\Middleware;

use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Exceptions\InvalidSignatureException;
use Arga\LaravelLine\Webhook\SignatureValidator;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when its X-Line-Signature header matches the raw body.
 * Registered as the "line.signature" middleware alias.
 */
final readonly class VerifyLineWebhookSignature
{
    public function __construct(
        private SignatureValidator $validator,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws InvalidSignatureException When the header is missing (400) or wrong (401).
     * @throws InvalidConfigurationException When the channel secret is not set.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $signature = $request->headers->get('X-Line-Signature');

        if (! $this->validator->isValid($request->getContent(), $signature)) {
            throw $signature === null || $signature === ''
                ? InvalidSignatureException::missing()
                : InvalidSignatureException::invalid();
        }

        return $next($request);
    }
}
