<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages;

use Arga\LaravelLine\Concerns\ChecksMessageValues;
use Arga\LaravelLine\Messages\Actions\Action;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;

/**
 * Quick reply buttons, shown at the bottom of the chat under a message. Add it to any message with
 * ->quickReply(). When a request has several messages, LINE shows the quick reply of the last one.
 *
 * Each addAction() returns a new QuickReply: QuickReply::make()->addAction(...)->addAction(...).
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#quick-reply
 *
 * @implements Arrayable<string, list<array<string, mixed>>>
 */
final readonly class QuickReply implements Arrayable
{
    use ChecksMessageValues;

    /** The most buttons LINE shows in one quick reply. */
    public const int MAX_ITEMS = 13;

    /** The longest label LINE accepts on a quick reply button. */
    public const int MAX_LABEL_LENGTH = 20;

    /**
     * The buttons, as LINE's quick reply button objects: {"type": "action", "action": {...}, "imageUrl"?: "..."}.
     *
     * @var list<array<string, mixed>>
     */
    public array $items;

    /**
     * @param  array<array-key, mixed>  $items  Quick reply button objects as LINE defines them. Usually built with addAction().
     *
     * @throws InvalidArgumentException When there are too many buttons or a button is not valid.
     */
    public function __construct(array $items = [])
    {
        $this->items = self::checkedItems($items);
    }

    public static function make(): self
    {
        return new self;
    }

    /**
     * Add a button. Returns a new QuickReply.
     *
     * @param  Action|array<string, mixed>  $action  An action object, or a LINE action array such as
     *                                               ['type' => 'camera', 'label' => 'Camera'].
     * @param  string|null  $imageUrl  An icon for the button: an HTTPS URL of a square PNG of at most 1 MB.
     *
     * @throws InvalidArgumentException When the quick reply is full or the button is not valid.
     */
    public function addAction(Action|array $action, ?string $imageUrl = null): self
    {
        $item = ['type' => 'action', 'action' => $action instanceof Action ? $action->toArray() : $action];

        if ($imageUrl !== null) {
            $item['imageUrl'] = $imageUrl;
        }

        return new self([...$this->items, $item]);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return ['items' => $this->items];
    }

    /**
     * @param  array<array-key, mixed>  $items
     * @return list<array<string, mixed>>
     */
    private static function checkedItems(array $items): array
    {
        if (count($items) > self::MAX_ITEMS) {
            throw new InvalidArgumentException(sprintf(
                'A quick reply has at most %d buttons; %d given.',
                self::MAX_ITEMS,
                count($items),
            ));
        }

        $checked = [];

        foreach ($items as $item) {
            $action = is_array($item) ? ($item['action'] ?? null) : null;

            if (! is_array($action) || ! is_string($action['type'] ?? null) || $action['type'] === '') {
                throw new InvalidArgumentException('Each quick reply button needs an action with a "type".');
            }

            $label = $action['label'] ?? null;

            if (! is_string($label) || trim($label) === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
                throw new InvalidArgumentException(sprintf(
                    'Each quick reply button needs a label of 1 to %d characters; got [%s].',
                    self::MAX_LABEL_LENGTH,
                    is_string($label) ? $label : get_debug_type($label),
                ));
            }

            $button = ['type' => 'action', 'action' => $action];
            $imageUrl = $item['imageUrl'] ?? null;

            if ($imageUrl !== null) {
                if (! is_string($imageUrl)) {
                    throw new InvalidArgumentException('The icon URL of a quick reply button must be a string.');
                }

                self::requireHttpsUrl($imageUrl, 'The icon URL of a quick reply button');
                $button['imageUrl'] = $imageUrl;
            }

            $checked[] = $button;
        }

        return $checked;
    }
}
