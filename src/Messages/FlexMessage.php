<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages;

use Arga\LaravelLine\Concerns\ChecksMessageValues;
use InvalidArgumentException;
use JsonException;

/**
 * A Flex message: a layout you design yourself, as a bubble or a carousel of bubbles.
 *
 * Build the contents in LINE's Flex Message Simulator and pass its JSON, or pass an array:
 * FlexMessage::make('Your order shipped', $bubbleJson). The message is immutable: each method
 * returns a new message, so use the value it returns.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#flex-message
 * @see https://developers.line.biz/flex-simulator/
 */
final readonly class FlexMessage implements Message
{
    use ChecksMessageValues;

    /** The longest alt text LINE accepts. */
    public const int MAX_ALT_TEXT_LENGTH = 1500;

    /**
     * @param  string  $altText  Text shown where the layout can't be, such as in push notifications. 1 to 1500 characters.
     * @param  array<array-key, mixed>  $contents  A bubble or carousel container: ['type' => 'bubble', ...].
     * @param  QuickReply|null  $quickReply  Quick reply buttons to show under the message.
     *
     * @throws InvalidArgumentException When the alt text or the contents are not valid, or the quick reply has no buttons.
     */
    public function __construct(
        public string $altText,
        public array $contents,
        public ?QuickReply $quickReply = null,
    ) {
        if (trim($altText) === '' || mb_strlen($altText) > self::MAX_ALT_TEXT_LENGTH) {
            throw new InvalidArgumentException(sprintf(
                'The alt text of a Flex message must be 1 to %d characters.',
                self::MAX_ALT_TEXT_LENGTH,
            ));
        }

        $type = $contents['type'] ?? null;

        if ($type !== 'bubble' && $type !== 'carousel') {
            throw new InvalidArgumentException(sprintf(
                'The contents of a Flex message must be a "bubble" or a "carousel"; got %s.%s',
                is_string($type) ? '"'.$type.'"' : 'no type',
                $type === 'flex' ? ' Pass only the "contents" part of the Flex message.' : '',
            ));
        }

        self::requireButtons($quickReply);
    }

    /**
     * @param  array<array-key, mixed>|string  $contents  A bubble or carousel container, as an array or as a JSON string.
     *
     * @throws InvalidArgumentException When the JSON is not valid, or the alt text or the contents are not valid.
     */
    public static function make(string $altText, array|string $contents): self
    {
        if (is_string($contents)) {
            try {
                $contents = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new InvalidArgumentException('The contents of a Flex message are not valid JSON: '.$e->getMessage(), 0, $e);
            }

            if (! is_array($contents)) {
                throw new InvalidArgumentException('The contents of a Flex message must be a JSON object.');
            }
        }

        return new self($altText, $contents);
    }

    /**
     * Show quick reply buttons under the message. Null removes them. Returns a new message.
     */
    public function quickReply(?QuickReply $quickReply): self
    {
        return new self($this->altText, $this->contents, $quickReply);
    }

    /**
     * @return array{type: 'flex', altText: string, contents: array<array-key, mixed>, quickReply?: array{items: list<array<string, mixed>>}}
     */
    public function toArray(): array
    {
        $message = ['type' => 'flex', 'altText' => $this->altText, 'contents' => $this->contents];

        if ($this->quickReply !== null) {
            $message['quickReply'] = $this->quickReply->toArray();
        }

        return $message;
    }
}
