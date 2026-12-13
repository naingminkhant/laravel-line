<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Events;

use Arga\LaravelLine\Concerns\ReadsWebhookPayload;
use Arga\LaravelLine\Data\Source;

/**
 * Fired for every event in a LINE webhook, of any type, before the typed event (if there is one).
 * Use it for event types without their own class, such as "unsend" or "memberJoined", or to log
 * or de-duplicate every event in one place.
 */
final readonly class LineWebhookReceived
{
    use ReadsWebhookPayload;

    /**
     * @param  string  $type  The event type, such as "message", "follow" or "unsend".
     * @param  Source|null  $source  Where the event came from. Some event types have none.
     * @param  string|null  $replyToken  Use it with LineMessaging::reply(). Only some event types have one,
     *                                   and there is none when $mode is "standby".
     * @param  int  $timestamp  When the event happened, in milliseconds since the Unix epoch.
     * @param  string  $mode  "active", or "standby" when another module handles the chat. Don't send messages in standby.
     * @param  string|null  $webhookEventId  LINE's unique ID for the event. It stays the same when LINE redelivers the event.
     * @param  bool  $isRedelivery  Whether LINE sent this event before (webhook redelivery).
     * @param  string|null  $destination  The user ID of the bot that got the webhook.
     * @param  array<array-key, mixed>  $payload  The event as LINE sent it.
     */
    public function __construct(
        public string $type,
        public ?Source $source = null,
        public ?string $replyToken = null,
        public int $timestamp = 0,
        public string $mode = 'active',
        public ?string $webhookEventId = null,
        public bool $isRedelivery = false,
        public ?string $destination = null,
        public array $payload = [],
    ) {}

    /**
     * Create the event from one entry of the webhook's "events" array.
     *
     * @param  array<array-key, mixed>  $event
     */
    public static function fromArray(array $event, ?string $destination = null): self
    {
        return new self(
            type: self::stringOrNull($event, 'type') ?? '',
            source: is_array($event['source'] ?? null) ? self::source($event) : null,
            replyToken: self::stringOrNull($event, 'replyToken'),
            timestamp: self::integer($event, 'timestamp'),
            mode: self::stringOrNull($event, 'mode') ?? 'active',
            webhookEventId: self::stringOrNull($event, 'webhookEventId'),
            isRedelivery: self::boolean($event, 'deliveryContext.isRedelivery'),
            destination: $destination,
            payload: $event,
        );
    }
}
