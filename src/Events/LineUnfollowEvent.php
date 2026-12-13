<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Events;

use Arga\LaravelLine\Concerns\ReadsWebhookPayload;
use Arga\LaravelLine\Data\Source;

/**
 * A user blocked the bot (an "unfollow" event). LINE sends no reply token: the user can't get messages anymore.
 */
final readonly class LineUnfollowEvent
{
    use ReadsWebhookPayload;

    /**
     * @param  Source  $source  The user.
     * @param  int  $timestamp  When the event happened, in milliseconds since the Unix epoch.
     * @param  string  $mode  "active", or "standby" when another module handles the chat.
     * @param  string|null  $webhookEventId  LINE's unique ID for the event. It stays the same when LINE redelivers the event.
     * @param  bool  $isRedelivery  Whether LINE sent this event before (webhook redelivery).
     * @param  string|null  $destination  The user ID of the bot that got the webhook.
     * @param  array<array-key, mixed>  $payload  The event as LINE sent it.
     */
    public function __construct(
        public Source $source,
        public int $timestamp = 0,
        public string $mode = 'active',
        public ?string $webhookEventId = null,
        public bool $isRedelivery = false,
        public ?string $destination = null,
        public array $payload = [],
    ) {}

    /**
     * Create the event from an "unfollow" entry of the webhook's "events" array.
     *
     * @param  array<array-key, mixed>  $event
     */
    public static function fromArray(array $event, ?string $destination = null): self
    {
        return new self(
            source: self::source($event),
            timestamp: self::integer($event, 'timestamp'),
            mode: self::stringOrNull($event, 'mode') ?? 'active',
            webhookEventId: self::stringOrNull($event, 'webhookEventId'),
            isRedelivery: self::boolean($event, 'deliveryContext.isRedelivery'),
            destination: $destination,
            payload: $event,
        );
    }
}
