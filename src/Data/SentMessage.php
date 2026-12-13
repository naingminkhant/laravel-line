<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Data;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Arr;

/**
 * One message that LINE sent for a reply or push request.
 *
 * @implements Arrayable<string, string>
 */
final readonly class SentMessage implements Arrayable
{
    /**
     * @param  string  $id  The message ID.
     * @param  string|null  $quoteToken  Lets a later message quote this one. Only for message types that can be quoted.
     */
    public function __construct(
        public string $id,
        public ?string $quoteToken = null,
    ) {}

    /**
     * Create the sent message from the JSON LINE returns.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $id = $data['id'] ?? null;

        return new self(
            // LINE documents the ID as a number but sends it as a string, because it is too big for a JSON number.
            id: is_int($id) ? (string) $id : Arr::string($data, 'id'),
            quoteToken: isset($data['quoteToken']) ? Arr::string($data, 'quoteToken') : null,
        );
    }

    /**
     * The sent message with LINE's own keys.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $data = ['id' => $this->id];

        if ($this->quoteToken !== null) {
            $data['quoteToken'] = $this->quoteToken;
        }

        return $data;
    }
}
