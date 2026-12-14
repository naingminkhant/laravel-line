<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages;

use Arga\LaravelLine\Concerns\ChecksMessageValues;
use InvalidArgumentException;

/**
 * A sticker message. Give a quote token to reply to (quote) an earlier message.
 *
 * StickerMessage::make('446', '1988')->quoteToken($token). The message is immutable: each method
 * returns a new message, so use the value it returns.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#sticker-message
 * @see https://developers.line.biz/en/docs/messaging-api/sticker-list/
 */
final readonly class StickerMessage implements Message
{
    use ChecksMessageValues;

    /**
     * @param  string  $packageId  The sticker package ID.
     * @param  string  $stickerId  The sticker ID.
     * @param  string|null  $quoteToken  The quote token of the message to quote, from a webhook event or a send result.
     * @param  QuickReply|null  $quickReply  Quick reply buttons to show under the message.
     *
     * @throws InvalidArgumentException When an ID is empty or the quick reply has no buttons.
     */
    public function __construct(
        public string $packageId,
        public string $stickerId,
        public ?string $quoteToken = null,
        public ?QuickReply $quickReply = null,
    ) {
        if (trim($packageId) === '' || trim($stickerId) === '') {
            throw new InvalidArgumentException('A sticker message needs a package ID and a sticker ID.');
        }

        self::requireButtons($quickReply);
    }

    public static function make(string $packageId, string $stickerId): self
    {
        return new self($packageId, $stickerId);
    }

    /**
     * Quote an earlier message. Null or '' sends no quote. Returns a new message.
     */
    public function quoteToken(?string $quoteToken): self
    {
        return new self($this->packageId, $this->stickerId, $quoteToken, $this->quickReply);
    }

    /**
     * Show quick reply buttons under the message. Null removes them. Returns a new message.
     */
    public function quickReply(?QuickReply $quickReply): self
    {
        return new self($this->packageId, $this->stickerId, $this->quoteToken, $quickReply);
    }

    /**
     * @return array{type: 'sticker', packageId: string, stickerId: string, quoteToken?: string, quickReply?: array{items: list<array<string, mixed>>}}
     */
    public function toArray(): array
    {
        $message = ['type' => 'sticker', 'packageId' => $this->packageId, 'stickerId' => $this->stickerId];

        if ($this->quoteToken !== null && $this->quoteToken !== '') {
            $message['quoteToken'] = $this->quoteToken;
        }

        if ($this->quickReply !== null) {
            $message['quickReply'] = $this->quickReply->toArray();
        }

        return $message;
    }
}
