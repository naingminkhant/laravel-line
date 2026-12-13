<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Webhook;

use Arga\LaravelLine\Events\LineFollowEvent;
use Arga\LaravelLine\Events\LineJoinEvent;
use Arga\LaravelLine\Events\LineLeaveEvent;
use Arga\LaravelLine\Events\LineMessageReceived;
use Arga\LaravelLine\Events\LinePostbackEvent;
use Arga\LaravelLine\Events\LineUnfollowEvent;
use Arga\LaravelLine\Events\LineWebhookReceived;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Throwable;

/**
 * Turns a LINE webhook body into Laravel events. For each LINE event it fires LineWebhookReceived,
 * then the typed event for that type (LineMessageReceived, LineFollowEvent and so on), if there is one.
 *
 * It never throws: an event that a listener fails on is reported to the exception handler, and the
 * other events still fire. It does not check the signature; the middleware does that.
 */
final readonly class WebhookHandler
{
    public function __construct(
        private Dispatcher $events,
        private ExceptionHandler $exceptions,
    ) {}

    /**
     * Fire the events for a decoded webhook body. Entries that are not objects are skipped.
     *
     * @param  array<array-key, mixed>  $payload  The decoded body: {"destination": "...", "events": [...]}.
     */
    public function handle(array $payload): void
    {
        $destination = is_string($payload['destination'] ?? null) && $payload['destination'] !== ''
            ? $payload['destination']
            : null;

        $events = is_array($payload['events'] ?? null) ? $payload['events'] : [];

        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }

            foreach ($this->laravelEvents($event, $destination) as $laravelEvent) {
                try {
                    $this->events->dispatch($laravelEvent);
                } catch (Throwable $e) {
                    $this->exceptions->report($e);
                }
            }
        }
    }

    /**
     * The Laravel events for one LINE event: the catch-all event, then the typed event, if the type has one.
     *
     * @param  array<array-key, mixed>  $event
     * @return list<object>
     */
    private function laravelEvents(array $event, ?string $destination): array
    {
        $received = LineWebhookReceived::fromArray($event, $destination);

        $typed = match ($received->type) {
            'message' => LineMessageReceived::fromArray($event, $destination),
            'follow' => LineFollowEvent::fromArray($event, $destination),
            'unfollow' => LineUnfollowEvent::fromArray($event, $destination),
            'postback' => LinePostbackEvent::fromArray($event, $destination),
            'join' => LineJoinEvent::fromArray($event, $destination),
            'leave' => LineLeaveEvent::fromArray($event, $destination),
            default => null,
        };

        return $typed === null ? [$received] : [$received, $typed];
    }
}
