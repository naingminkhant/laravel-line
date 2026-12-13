<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages;

use InvalidArgumentException;

/**
 * A text message. Give a quote token to reply to (quote) an earlier message.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#text-message
 */
final readonly class TextMessage implements Message
{
    /**
     * @param  string  $text  The message text.
     * @param  string|null  $quoteToken  The quote token of the message to quote, from a webhook event or a send result.
     */
    public function __construct(
        public string $text,
        public ?string $quoteToken = null,
    ) {
        if ($text === '') {
            throw new InvalidArgumentException('The text of a text message must not be empty.');
        }
    }

    /**
     * @return array{type: 'text', text: string, quoteToken?: string}
     */
    public function toArray(): array
    {
        $message = ['type' => 'text', 'text' => $this->text];

        if ($this->quoteToken !== null && $this->quoteToken !== '') {
            $message['quoteToken'] = $this->quoteToken;
        }

        return $message;
    }
}
