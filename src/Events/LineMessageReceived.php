<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Events;

use Arga\LaravelLine\Concerns\ReadsWebhookPayload;
use Arga\LaravelLine\Data\Source;

/**
 * A user sent a message to the bot, in a 1:1 chat, a group or a multi-person chat (a "message" event).
 */
final readonly class LineMessageReceived
{
    use ReadsWebhookPayload;

    /**
     * @param  Source  $source  Where the message came from.
     * @param  string|null  $replyToken  Use it with LineMessaging::reply(). There is none when $mode is "standby".
     * @param  string  $messageId  The message ID.
     * @param  string  $messageType  "text", "image", "video", "audio", "file", "location" or "sticker".
     * @param  string|null  $text  The text, for text messages (and message stickers).
     * @param  string|null  $quoteToken  Pass it to TextMessage or StickerMessage to quote this message.
     *                                   Only text, image, video and sticker messages have one.
     * @param  string|null  $markAsReadToken  Use it with LineMessaging::markAsRead(). LINE does not always send one.
     * @param  array<array-key, mixed>  $message  The message object as LINE sent it, for fields such as
     *                                            "stickerId", "fileName" or "latitude".
     * @param  int  $timestamp  When the message was sent, in milliseconds since the Unix epoch.
     * @param  string  $mode  "active", or "standby" when another module handles the chat. Don't send messages in standby.
     * @param  string|null  $webhookEventId  LINE's unique ID for the event. It stays the same when LINE redelivers the event.
     * @param  bool  $isRedelivery  Whether LINE sent this event before (webhook redelivery).
     * @param  string|null  $destination  The user ID of the bot that got the webhook.
     * @param  array<array-key, mixed>  $payload  The event as LINE sent it.
     */
    public function __construct(
        public Source $source,
        public ?string $replyToken = null,
        public string $messageId = '',
        public string $messageType = 'text',
        public ?string $text = null,
        public ?string $quoteToken = null,
        public ?string $markAsReadToken = null,
        public array $message = [],
        public int $timestamp = 0,
        public string $mode = 'active',
        public ?string $webhookEventId = null,
        public bool $isRedelivery = false,
        public ?string $destination = null,
        public array $payload = [],
    ) {}

    /**
     * Create the event from a "message" entry of the webhook's "events" array.
     *
     * @param  array<array-key, mixed>  $event
     */
    public static function fromArray(array $event, ?string $destination = null): self
    {
        return new self(
            source: self::source($event),
            replyToken: self::stringOrNull($event, 'replyToken'),
            messageId: self::stringOrNull($event, 'message.id') ?? '',
            messageType: self::stringOrNull($event, 'message.type') ?? '',
            text: self::stringOrNull($event, 'message.text'),
            quoteToken: self::stringOrNull($event, 'message.quoteToken'),
            markAsReadToken: self::stringOrNull($event, 'message.markAsReadToken'),
            message: self::arrayOrEmpty($event, 'message'),
            timestamp: self::integer($event, 'timestamp'),
            mode: self::stringOrNull($event, 'mode') ?? 'active',
            webhookEventId: self::stringOrNull($event, 'webhookEventId'),
            isRedelivery: self::boolean($event, 'deliveryContext.isRedelivery'),
            destination: $destination,
            payload: $event,
        );
    }
}
