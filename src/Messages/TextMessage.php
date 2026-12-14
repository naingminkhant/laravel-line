<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages;

use Arga\LaravelLine\Concerns\ChecksMessageValues;
use InvalidArgumentException;

/**
 * A text message. Give a quote token to reply to (quote) an earlier message.
 *
 * TextMessage::make('Hello')->quoteToken($token)->quickReply($quickReply). The message is immutable:
 * each method returns a new message, so use the value it returns.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#text-message
 */
final readonly class TextMessage implements Message
{
    use ChecksMessageValues;

    /**
     * @param  string  $text  The message text, at most 5000 characters.
     * @param  string|null  $quoteToken  The quote token of the message to quote, from a webhook event or a send result.
     * @param  QuickReply|null  $quickReply  Quick reply buttons to show under the message.
     *
     * @throws InvalidArgumentException When the text is empty or the quick reply has no buttons.
     */
    public function __construct(
        public string $text,
        public ?string $quoteToken = null,
        public ?QuickReply $quickReply = null,
    ) {
        if ($text === '') {
            throw new InvalidArgumentException('The text of a text message must not be empty.');
        }

        self::requireButtons($quickReply);
    }

    public static function make(string $text): self
    {
        return new self($text);
    }

    /**
     * Quote an earlier message. Null or '' sends no quote. Returns a new message.
     */
    public function quoteToken(?string $quoteToken): self
    {
        return new self($this->text, $quoteToken, $this->quickReply);
    }

    /**
     * Show quick reply buttons under the message. Null removes them. Returns a new message.
     */
    public function quickReply(?QuickReply $quickReply): self
    {
        return new self($this->text, $this->quoteToken, $quickReply);
    }

    /**
     * @return array{type: 'text', text: string, quoteToken?: string, quickReply?: array{items: list<array<string, mixed>>}}
     */
    public function toArray(): array
    {
        $message = ['type' => 'text', 'text' => $this->text];

        if ($this->quoteToken !== null && $this->quoteToken !== '') {
            $message['quoteToken'] = $this->quoteToken;
        }

        if ($this->quickReply !== null) {
            $message['quickReply'] = $this->quickReply->toArray();
        }

        return $message;
    }
}
