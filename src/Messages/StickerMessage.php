<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages;

use InvalidArgumentException;

/**
 * A sticker message. Give a quote token to reply to (quote) an earlier message.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#sticker-message
 * @see https://developers.line.biz/en/docs/messaging-api/sticker-list/
 */
final readonly class StickerMessage implements Message
{
    /**
     * @param  string  $packageId  The sticker package ID.
     * @param  string  $stickerId  The sticker ID.
     * @param  string|null  $quoteToken  The quote token of the message to quote, from a webhook event or a send result.
     */
    public function __construct(
        public string $packageId,
        public string $stickerId,
        public ?string $quoteToken = null,
    ) {
        if (trim($packageId) === '' || trim($stickerId) === '') {
            throw new InvalidArgumentException('A sticker message needs a package ID and a sticker ID.');
        }
    }

    /**
     * @return array{type: 'sticker', packageId: string, stickerId: string, quoteToken?: string}
     */
    public function toArray(): array
    {
        $message = ['type' => 'sticker', 'packageId' => $this->packageId, 'stickerId' => $this->stickerId];

        if ($this->quoteToken !== null && $this->quoteToken !== '') {
            $message['quoteToken'] = $this->quoteToken;
        }

        return $message;
    }
}
