<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Events;

use Arga\LaravelLine\Concerns\ReadsWebhookPayload;
use Arga\LaravelLine\Data\Source;

/**
 * A user added the bot as a friend, or unblocked it (a "follow" event).
 */
final readonly class LineFollowEvent
{
    use ReadsWebhookPayload;

    /**
     * @param  Source  $source  The user.
     * @param  string|null  $replyToken  Use it with LineMessaging::reply(). There is none when $mode is "standby".
     * @param  bool  $isUnblocked  True when the user unblocked the bot, false when they added it as a friend.
     *                             LINE does not guarantee that this is always right.
     * @param  int  $timestamp  When the event happened, in milliseconds since the Unix epoch.
     * @param  string  $mode  "active", or "standby" when another module handles the chat. Don't send messages in standby.
     * @param  string|null  $webhookEventId  LINE's unique ID for the event. It stays the same when LINE redelivers the event.
     * @param  bool  $isRedelivery  Whether LINE sent this event before (webhook redelivery).
     * @param  string|null  $destination  The user ID of the bot that got the webhook.
     * @param  array<array-key, mixed>  $payload  The event as LINE sent it.
     */
    public function __construct(
        public Source $source,
        public ?string $replyToken = null,
        public bool $isUnblocked = false,
        public int $timestamp = 0,
        public string $mode = 'active',
        public ?string $webhookEventId = null,
        public bool $isRedelivery = false,
        public ?string $destination = null,
        public array $payload = [],
    ) {}

    /**
     * Create the event from a "follow" entry of the webhook's "events" array.
     *
     * @param  array<array-key, mixed>  $event
     */
    public static function fromArray(array $event, ?string $destination = null): self
    {
        return new self(
            source: self::source($event),
            replyToken: self::stringOrNull($event, 'replyToken'),
            isUnblocked: self::boolean($event, 'follow.isUnblocked'),
            timestamp: self::integer($event, 'timestamp'),
            mode: self::stringOrNull($event, 'mode') ?? 'active',
            webhookEventId: self::stringOrNull($event, 'webhookEventId'),
            isRedelivery: self::boolean($event, 'deliveryContext.isRedelivery'),
            destination: $destination,
            payload: $event,
        );
    }
}
