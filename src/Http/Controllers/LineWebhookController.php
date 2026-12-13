<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Http\Controllers;

use Arga\LaravelLine\Http\Middleware\VerifyLineWebhookSignature;
use Arga\LaravelLine\Webhook\WebhookHandler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;

/**
 * Receives LINE webhooks: fires a Laravel event for each LINE event and answers LINE with 200.
 *
 * It applies the signature middleware itself, so any route to it is checked, even one
 * registered without the "line.signature" middleware.
 */
final class LineWebhookController implements HasMiddleware
{
    /**
     * @return list<class-string>
     */
    public static function middleware(): array
    {
        return [VerifyLineWebhookSignature::class];
    }

    public function __invoke(Request $request, WebhookHandler $handler): Response
    {
        $payload = json_decode($request->getContent(), true);

        // A body that is not a JSON object has no events. LINE still gets 200.
        $handler->handle(is_array($payload) ? $payload : []);

        return new Response(status: 200);
    }
}
