<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages\Actions;

use Arga\LaravelLine\Concerns\ChecksMessageValues;

/**
 * When tapped, the user sends a text message, such as "Yes".
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#message-action
 */
final readonly class MessageAction implements Action
{
    use ChecksMessageValues;

    /** The text the user sends. */
    public string $text;

    /**
     * @param  string  $label  The button label. In a quick reply it is 1 to 20 characters.
     * @param  string|null  $text  The text the user sends, at most 300 characters. Defaults to the label.
     */
    public function __construct(
        public string $label,
        ?string $text = null,
    ) {
        self::requireValue($label, 'The label of a message action');

        $this->text = $text ?? $label;

        self::requireValue($this->text, 'The text of a message action');
    }

    public static function make(string $label, ?string $text = null): self
    {
        return new self($label, $text);
    }

    /**
     * @return array{type: 'message', label: string, text: string}
     */
    public function toArray(): array
    {
        return ['type' => 'message', 'label' => $this->label, 'text' => $this->text];
    }
}
