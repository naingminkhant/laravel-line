<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages\Actions;

use Arga\LaravelLine\Concerns\ChecksMessageValues;

/**
 * When tapped, LINE sends a postback event with $data to your webhook (LinePostbackEvent).
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#postback-action
 */
final readonly class PostbackAction implements Action
{
    use ChecksMessageValues;

    /**
     * @param  string  $label  The button label. In a quick reply it is 1 to 20 characters.
     * @param  string  $data  The data your webhook gets, at most 300 characters, such as "action=buy&itemId=123".
     * @param  string|null  $displayText  Text shown in the chat as the user's message when they tap. Optional.
     */
    public function __construct(
        public string $label,
        public string $data,
        public ?string $displayText = null,
    ) {
        self::requireValue($label, 'The label of a postback action');
        self::requireValue($data, 'The data of a postback action');
    }

    public static function make(string $label, string $data): self
    {
        return new self($label, $data);
    }

    /**
     * Show this text in the chat as the user's message when they tap. Returns a new action.
     */
    public function displayText(?string $displayText): self
    {
        return new self($this->label, $this->data, $displayText);
    }

    /**
     * @return array{type: 'postback', label: string, data: string, displayText?: string}
     */
    public function toArray(): array
    {
        $action = ['type' => 'postback', 'label' => $this->label, 'data' => $this->data];

        if ($this->displayText !== null && $this->displayText !== '') {
            $action['displayText'] = $this->displayText;
        }

        return $action;
    }
}
