<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Events;

use Arga\LaravelLine\Concerns\ReadsWebhookPayload;
use Arga\LaravelLine\Data\Source;

/**
 * A user tapped a postback action, such as a button, a rich menu area or a date picker (a "postback" event).
 */
final readonly class LinePostbackEvent
{
    use ReadsWebhookPayload;

    /**
     * @param  Source  $source  Where the action came from.
     * @param  string|null  $replyToken  Use it with LineMessaging::reply(). There is none when $mode is "standby".
     * @param  string  $data  The "data" of the postback action, such as "action=buy&itemId=123".
     * @param  array<array-key, mixed>  $params  Extra values: "date", "time" or "datetime" from a date picker,
     *                                           or "newRichMenuAliasId" and "status" from a rich menu switch.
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
        public string $data = '',
        public array $params = [],
        public int $timestamp = 0,
        public string $mode = 'active',
        public ?string $webhookEventId = null,
        public bool $isRedelivery = false,
        public ?string $destination = null,
        public array $payload = [],
    ) {}

    /**
     * Create the event from a "postback" entry of the webhook's "events" array.
     *
     * @param  array<array-key, mixed>  $event
     */
    public static function fromArray(array $event, ?string $destination = null): self
    {
        return new self(
            source: self::source($event),
            replyToken: self::stringOrNull($event, 'replyToken'),
            data: self::stringOrNull($event, 'postback.data') ?? '',
            params: self::arrayOrEmpty($event, 'postback.params'),
            timestamp: self::integer($event, 'timestamp'),
            mode: self::stringOrNull($event, 'mode') ?? 'active',
            webhookEventId: self::stringOrNull($event, 'webhookEventId'),
            isRedelivery: self::boolean($event, 'deliveryContext.isRedelivery'),
            destination: $destination,
            payload: $event,
        );
    }
}
